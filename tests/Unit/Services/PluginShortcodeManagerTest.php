<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Models\\User;
use App\\Services\\ApiTokenService;
use App\\Services\\PluginServiceGatewayContract;
use App\\Services\\PluginShortcodeManager;
use Illuminate\\Support\\Facades\\Auth;
use Tests\\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_plugin_shortcode_fails_closed_without_an_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);

        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
        );

        self::assertSame(
            '<span class="plugin-unavailable" data-plugin="alpha">Plugin unavailable</span>',
            $manager->render('[alpha/greet name="Ada"]welcome[/alpha/greet]')
        );
    }

    public function test_slash_namespaced_shortcode_is_dispatched_to_its_plugin(): void
    {
        $user = new User();
        $user->id = 42;
        Auth::shouldReceive('user')->once()->andReturn($user);

        $tokens = $this->createMock(ApiTokenService::class);
        $tokens->expects(self::once())
            ->method('issueDelegation')
            ->with($user, 'eduplugin', ['shortcodes.render'])
            ->willReturn('opaque-one-shot-token');
        $tokens->expects(self::once())
            ->method('revoke')
            ->with('opaque-one-shot-token');

        $gateway = $this->createMock(PluginServiceGatewayContract::class);
        $gateway->expects(self::once())
            ->method('post')
            ->with(
                'eduplugin',
                'shortcodes/render',
                [
                    'tag' => 'course-list',
                    'attributes' => [],
                    'content' => '',
                ],
                'opaque-one-shot-token'
            )
            ->willReturn(['success' => true, 'html' => '<strong>My courses</strong>']);

        $manager = new PluginShortcodeManager($gateway, $tokens);
        $rendered = $manager->render('[eduplugin/course-list]');

        self::assertStringContainsString('My courses', $rendered);
        self::assertStringContainsString('strong', $rendered);
    }

    public function test_legacy_colon_namespace_is_not_dispatched(): void
    {
        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
        );
        $legacy = '[alpha:greet name="Ada"]';

        self::assertSame($legacy, $manager->render($legacy));
    }
}
