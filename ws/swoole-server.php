<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use App\WebSocket\WsNetworkPolicy;
use App\WebSocket\WsTokenAuthenticator;
use Illuminate\Contracts\Console\Kernel;
use Swoole\Timer;
use Swoole\WebSocket\Server;

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (!config('websocket.ws_enabled', false)) {
    fwrite(STDERR, "WebSocket service is disabled. Set WEBSOCKET_ENABLED=true after configuring TLS and authentication.\n");
    exit(1);
}

$wsConfig = config('websocket.swoole', []);
$host = (string) ($wsConfig['host'] ?? '127.0.0.1');
$port = (int) ($wsConfig['port'] ?? 9502);
if (!WsNetworkPolicy::isLoopback($host)) {
    fwrite(STDERR, "WebSocket servers must bind to a loopback IP. Expose them through a TLS-terminating reverse proxy.\\n");
    exit(1);
}
// One worker keeps the in-memory connection registry consistent. Scale only after adding a shared broker.
$workerCount = 1;
$maxConnections = max(1, min(10000, (int) ($wsConfig['max_conn'] ?? 1000)));
$maxMessageBytes = max(1024, min(1048576, (int) config('websocket.max_message_bytes', 65536)));

$server = new Server($host, $port);
$server->set([
    'worker_num' => $workerCount,
    'max_conn' => $maxConnections,
    'package_max_length' => $maxMessageBytes,
    'max_request' => max(100, min(100000, (int) ($wsConfig['max_request'] ?? 10000))),
    'daemonize' => in_array('--daemon', $_SERVER['argv'] ?? [], true),
    'heartbeat_idle_time' => 60,
    'heartbeat_check_interval' => 10,
]);

$authenticated = [];
$messageWindows = [];
$authenticator = app(WsTokenAuthenticator::class);

$server->on('open', static function (Server $server, object $request) use (&$authenticated, $authenticator): void {
    $authorization = $request->header['authorization'] ?? '';
    if (!is_string($authorization) || !preg_match('/^Bearer\s+([^\s]+)$/i', trim($authorization), $matches)) {
        $server->disconnect($request->fd, 1008, 'Unauthorized');
        return;
    }

    $identity = $authenticator->authenticate($matches[1]);
    if ($identity === null) {
        $server->disconnect($request->fd, 1008, 'Unauthorized');
        return;
    }

    $authenticated[$request->fd] = $identity;
});

$server->on('message', static function (Server $server, object $frame) use (&$authenticated, &$messageWindows, $maxMessageBytes): void {
    if (!is_string($frame->data) || strlen($frame->data) > $maxMessageBytes) {
        $server->disconnect($frame->fd, 1009, 'Message too big');
        return;
    }

    $sender = $authenticated[$frame->fd] ?? null;
    if ($sender === null || !in_array('messages.write', $sender['scopes'], true)) {
        $server->disconnect($frame->fd, 1008, 'Forbidden');
        return;
    }

    $now = time();
    $window = $messageWindows[$frame->fd] ?? ['started_at' => $now, 'count' => 0];
    if ($now - $window['started_at'] >= 60) {
        $window = ['started_at' => $now, 'count' => 0];
    }
    if ($window['count'] >= 30) {
        return;
    }
    $window['count']++;
    $messageWindows[$frame->fd] = $window;

    $message = json_decode($frame->data, true);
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

    foreach ($authenticated as $fd => $recipient) {
        if (
            $recipient['user_id'] === $recipientId
            && in_array('messages.read', $recipient['scopes'], true)
            && $server->isEstablished($fd)
        ) {
            $server->push($fd, $payload);
        }
    }
});

$server->on('close', static function (Server $server, int $fd) use (&$authenticated, &$messageWindows): void {
    unset($authenticated[$fd], $messageWindows[$fd]);
});

Timer::tick(30000, static function () use ($server, &$authenticated): void {
    $payload = json_encode(['act' => 'heartbeat', 'time' => time()]);
    if (!is_string($payload)) {
        return;
    }

    foreach (array_keys($authenticated) as $fd) {
        if ($server->isEstablished($fd)) {
            $server->push($fd, $payload);
        }
    }
});

$server->start();
