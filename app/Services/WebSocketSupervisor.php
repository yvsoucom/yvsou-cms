<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use Illuminate\Support\Facades\File;

final class WebSocketSupervisor
{
    public static function generateConfig(string $driver): string
    {
        if (!in_array($driver, ['workerman', 'swoole'], true)) {
            throw new InvalidArgumentException('Unsupported WebSocket driver.');
        }

        if (!config('websocket.ws_enabled', false)) {
            throw new InvalidArgumentException('WebSocket service is disabled.');
        }

        $base = base_path('ws');
        $confPath = storage_path("ws-{$driver}.conf");
        $host = (string) config('websocket.host', '127.0.0.1');
        $port = (int) config('websocket.port', 8080);

        $template = $driver === 'swoole'
            ? "[program:yvsou-ws]\ncommand=" . PHP_BINARY . " {$base}/swoole-server.php --daemon\ndirectory=" . base_path() . "\nautostart=true\nautorestart=true\nuser=www-data\nredirect_stderr=true\nstdout_logfile=" . storage_path('logs/websocket.log') . "\n"
            : "[program:yvsou-ws]\ncommand=" . PHP_BINARY . " {$base}/workerman-server.php start -d\ndirectory=" . base_path() . "\nautostart=true\nautorestart=true\nuser=www-data\nredirect_stderr=true\nstdout_logfile=" . storage_path('logs/websocket.log') . "\n";

        File::ensureDirectoryExists(dirname($confPath));
        File::put($confPath, $template);

        return $confPath;
    }
}
