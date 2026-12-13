<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WebSocketDisabledByDefaultTest extends TestCase
{
    #[Test]
    public function websocket_server_commands_refuse_to_start_when_disabled(): void
    {
        config(['websocket.ws_enabled' => false]);

        $this->artisan('ws:start')
            ->expectsOutputToContain('disabled')
            ->assertExitCode(1);

        $this->artisan('ws:control', ['action' => 'start'])
            ->expectsOutputToContain('disabled')
            ->assertExitCode(1);
    }
}
