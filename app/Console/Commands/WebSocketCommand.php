<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

final class WebSocketCommand extends Command
{
    protected $signature = 'ws:control {action : start, stop, or status} {--daemon}';
    protected $description = 'Control the authenticated WebSocket server';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        if (!in_array($action, ['start', 'stop', 'status'], true)) {
            $this->error('Unknown WebSocket action.');
            return self::INVALID;
        }

        $driver = (string) config('websocket.ws_driver', 'workerman');
        if (!in_array($driver, ['workerman', 'swoole'], true)) {
            $this->error('Invalid WebSocket driver configured.');
            return self::FAILURE;
        }

        if ($action === 'start' && !config('websocket.ws_enabled', false)) {
            $this->error('WebSocket service is disabled. Set WEBSOCKET_ENABLED=true only after configuring TLS and scoped API tokens.');
            return self::FAILURE;
        }

        if ($driver === 'swoole' && $action !== 'start') {
            $this->error('Swoole lifecycle must be managed by the configured process supervisor.');
            return self::FAILURE;
        }

        if ($driver === 'swoole' && !extension_loaded('swoole')) {
            $this->error('The Swoole PHP extension is not installed.');
            return self::FAILURE;
        }

        $script = base_path('ws/' . $driver . '-server.php');
        if (!is_file($script)) {
            $this->error('WebSocket server script is missing.');
            return self::FAILURE;
        }

        $command = [PHP_BINARY, $script];
        if ($driver === 'workerman') {
            $command[] = $action;
            if ($action === 'start' && $this->option('daemon')) {
                $command[] = '-d';
            }
        } elseif ($this->option('daemon')) {
            $command[] = '--daemon';
        }

        $process = new Process($command, base_path());
        $process->setTimeout(null);
        $exitCode = $process->run(function (string $type, string $buffer): void {
            $this->output->write($buffer);
        });

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }
}
