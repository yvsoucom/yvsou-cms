<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use App\WebSocket\WsNetworkPolicy;
use App\WebSocket\WsTokenAuthenticator;
use Workerman\Connection\TcpConnection;
use Workerman\Timer;
use Workerman\Worker;

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (!config('websocket.ws_enabled', false)) {
    fwrite(STDERR, "WebSocket service is disabled. Set WEBSOCKET_ENABLED=true after configuring TLS and authentication.\n");
    exit(1);
}

$wsConfig = config('websocket.workerman', []);
$host = (string) config('websocket.host', '127.0.0.1');
$port = (int) config('websocket.port', 8080);
if (!WsNetworkPolicy::isLoopback($host)) {
    fwrite(STDERR, "WebSocket servers must bind to a loopback IP. Expose them through a TLS-terminating reverse proxy.\\n");
    exit(1);
}
// One worker keeps the in-memory connection registry consistent. Scale only after adding a shared broker.
$workerCount = 1;
$heartbeatInterval = max(5, min(120, (int) ($wsConfig['heartbeat_interval'] ?? 30)));
$maxMessageBytes = max(1024, min(1048576, (int) config('websocket.max_message_bytes', 65536)));
Worker::$maxPackageSize = $maxMessageBytes;

$worker = new Worker("websocket://{$host}:{$port}");
$worker->count = $workerCount;

$connections = [];
$authenticated = [];
$messageWindows = [];
$authenticator = app(WsTokenAuthenticator::class);

$worker->onConnect = static function (TcpConnection $connection) use (&$connections): void {
    $connections[$connection->id] = $connection;
};

$worker->onWebSocketConnect = static function (TcpConnection $connection, string $httpBuffer) use (&$authenticated, $authenticator): void {
    if (!preg_match('/^Authorization:\s*Bearer\s+([^\s]+)/im', $httpBuffer, $matches)) {
        $connection->close();
        return;
    }

    $identity = $authenticator->authenticate($matches[1]);
    if ($identity === null) {
        $connection->close();
        return;
    }

    $authenticated[$connection->id] = $identity;
};

$worker->onMessage = static function (TcpConnection $connection, string $data) use (&$connections, &$authenticated, &$messageWindows, $maxMessageBytes): void {
    if (strlen($data) > $maxMessageBytes) {
        $connection->close();
        return;
    }

    $sender = $authenticated[$connection->id] ?? null;
    if ($sender === null || !in_array('messages.write', $sender['scopes'], true)) {
        $connection->close();
        return;
    }

    $now = time();
    $window = $messageWindows[$connection->id] ?? ['started_at' => $now, 'count' => 0];
    if ($now - $window['started_at'] >= 60) {
        $window = ['started_at' => $now, 'count' => 0];
    }
    if ($window['count'] >= 30) {
        return;
    }
    $window['count']++;
    $messageWindows[$connection->id] = $window;

    $message = json_decode($data, true);
    if (!is_array($message) || ($message['act'] ?? null) !== 'direct') {
        return;
    }

    $recipientId = filter_var($message['to'] ?? null, FILTER_VALIDATE_INT);
    $body = $message['msg'] ?? null;
    if ($recipientId === false || $recipientId < 1 || !is_string($body) || trim($body) === '' || mb_strlen($body) > 4000) {
        return;
    }

    $payload = json_encode([
        'act' => 'direct',
        'from' => $sender['user_id'],
        'msg' => $body,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    if (!is_string($payload)) {
        return;
    }

    foreach ($authenticated as $connectionId => $recipient) {
        if (
            $recipient['user_id'] === $recipientId
            && in_array('messages.read', $recipient['scopes'], true)
            && isset($connections[$connectionId])
        ) {
            $connections[$connectionId]->send($payload);
        }
    }
};

$worker->onClose = static function (TcpConnection $connection) use (&$connections, &$authenticated, &$messageWindows): void {
    unset($connections[$connection->id], $authenticated[$connection->id], $messageWindows[$connection->id]);
};

Timer::add($heartbeatInterval, static function () use (&$connections, &$authenticated): void {
    $payload = json_encode(['act' => 'heartbeat', 'time' => time()]);
    if (!is_string($payload)) {
        return;
    }

    foreach ($connections as $connectionId => $connection) {
        if (isset($authenticated[$connectionId])) {
            $connection->send($payload);
        }
    }
});

Worker::runAll();
