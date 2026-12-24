<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\PluginInstanceRegistry;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_shortcode_fails_closed_without_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);
        $manager = new PluginShortcodeManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
            $this->createMock(PluginInstanceRegistry::class),
        );
        self::assertStringContainsString('Plugin unavailable', $manager->render('[alpha/greet]'));
    }

    public function test_namespaced_shortcode_uses_registered_instance_and_user_delegation(): void
    {
        $user = new User();
        $user->id = 42;
        Auth::shouldReceive('user')->once()->andReturn($user);

        $registry = $this->createMock(PluginInstanceRegistry::class);
        $registry->expects(self::once())->method('routable')->with('eduplugin')->willReturn([
            'instance_id' => 'instance-edu-0001',
        ]);
        $tokens = $this->createMock(ApiTokenService::class);
        $tokens->expects(self::once())->method('issueDelegation')->with(
            $user, 'eduplugin', ['shortcodes.render'], 'instance-edu-0001'
        )->willReturn('one-shot-token');
        $tokens->expects(self::once())->method('revoke')->with('one-shot-token');
        $gateway = $this->createMock(PluginServiceGatewayContract::class);
        $gateway->expects(self::once())->method('post')->with(
            'eduplugin', 'shortcodes/render',
            ['tag' => 'course-list', 'attributes' => [], 'content' => ''],
            'one-shot-token', 'instance-edu-0001'
        )->willReturn(['html' => '<strong>Courses</strong>']);

        $rendered = (new PluginShortcodeManager($gateway, $tokens, $registry))->render('[eduplugin/course-list]');
        self::assertStringContainsString('Courses', $rendered);
    }
}
