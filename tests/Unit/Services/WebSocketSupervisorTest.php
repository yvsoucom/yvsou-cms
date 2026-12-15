<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\WebSocketSupervisor;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

final class WebSocketSupervisorTest extends TestCase
{
    public function test_it_rejects_unknown_websocket_drivers(): void
    {
        config(['websocket.ws_enabled' => true]);

        $this->expectException(InvalidArgumentException::class);
        WebSocketSupervisor::generateConfig('unknown');
    }

    public function test_it_refuses_to_generate_a_supervisor_config_when_websockets_are_disabled(): void
    {
        config(['websocket.ws_enabled' => false]);

        $this->expectException(InvalidArgumentException::class);
        WebSocketSupervisor::generateConfig('workerman');
    }

    public function test_it_generates_a_workerman_supervisor_config_when_enabled(): void
    {
        config(['websocket.ws_enabled' => true]);

        $path = WebSocketSupervisor::generateConfig('workerman');

        try {
            self::assertFileExists($path);
            $contents = File::get($path);
            self::assertStringContainsString('[program:yvsou-ws]', $contents);
            self::assertStringContainsString('workerman-server.php start', $contents);
            self::assertStringContainsString('autostart=true', $contents);
            self::assertStringContainsString('autorestart=true', $contents);
        } finally {
            File::delete($path);
        }
    }

    public function test_it_generates_a_swoole_supervisor_config_when_enabled(): void
    {
        config(['websocket.ws_enabled' => true]);

        $path = WebSocketSupervisor::generateConfig('swoole');

        try {
            self::assertFileExists($path);
            self::assertStringContainsString('swoole-server.php', File::get($path));
        } finally {
            File::delete($path);
        }
    }
}
