<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use App\Services\PluginSupervisorManager;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_plugin_shortcode_fails_closed_without_an_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);
        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
            $this->supervisor(),
        );
        self::assertSame(
            '<span class="plugin-unavailable" data-plugin="alpha">Plugin unavailable</span>',
            $manager->render('[alpha/greet name="Ada"]welcome[/alpha/greet]')
        );
    }

    public function test_slash_namespaced_shortcode_is_dispatched_to_its_plugin_instance(): void
    {
        $user = new User();
        $user->id = 42;
        Auth::shouldReceive('user')->once()->andReturn($user);

        $tokens = $this->createMock(ApiTokenService::class);
        $tokens->expects(self::once())->method('issueDelegation')
            ->with($user, 'eduplugin', ['shortcodes.render'], 'instance-edu-0001')
            ->willReturn('opaque-one-shot-token');
        $tokens->expects(self::once())->method('revoke')->with('opaque-one-shot-token');

        $gateway = $this->createMock(PluginServiceGatewayContract::class);
        $gateway->expects(self::once())->method('post')->with(
            'eduplugin',
            'shortcodes/render',
            ['tag' => 'course-list', 'attributes' => [], 'content' => ''],
            'opaque-one-shot-token',
            'instance-edu-0001'
        )->willReturn(['success' => true, 'html' => '<strong>My courses</strong>']);

        $manager = new PluginShortcodeManager($gateway, $tokens, $this->supervisor());
        $rendered = $manager->render('[eduplugin/course-list]');
        self::assertStringContainsString('My courses', $rendered);
        self::assertStringContainsString('strong', $rendered);
    }

    public function test_legacy_colon_namespace_is_not_dispatched(): void
    {
        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
            $this->supervisor(),
        );
        $legacy = '[alpha:greet name="Ada"]';
        self::assertSame($legacy, $manager->render($legacy));
    }

    private function supervisor(): PluginSupervisorManager
    {
        return new PluginSupervisorManager(fn (array $request): array => [
            'protocol_version' => 1,
            'request_id' => $request['request_id'],
            'status' => 'ok',
            'code' => 'ok',
            'data' => ['generation' => 1, 'updated_at' => time(), 'instances' => [[
                'instance_id' => 'instance-edu-0001',
                'plugin' => 'eduplugin',
                'status' => 'running',
                'heartbeat_at' => time(),
            ]]],
        ]);
    }
}
