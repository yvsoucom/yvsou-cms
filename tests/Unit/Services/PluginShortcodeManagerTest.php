<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ApiTokenService;
use App\Services\PluginServiceGateway;
use App\Services\PluginShortcodeManager;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_plugin_shortcode_fails_closed_without_an_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);

        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGateway::class),
            $this->createMock(ApiTokenService::class),
        );

        self::assertSame(
            '<span class="plugin-unavailable" data-plugin="alpha">Plugin unavailable</span>',
            $manager->render('[alpha/greet name="Ada"]welcome[/alpha/greet]')
        );
    }

    public function test_legacy_colon_namespace_is_not_dispatched(): void
    {
        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGateway::class),
            $this->createMock(ApiTokenService::class),
        );
        $legacy = '[alpha:greet name="Ada"]';

        self::assertSame($legacy, $manager->render($legacy));
    }
}
