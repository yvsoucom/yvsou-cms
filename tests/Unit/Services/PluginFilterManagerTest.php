<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\PluginFilterManager;
use App\Services\PluginInstanceRegistry;
use App\Services\PluginServiceGatewayContract;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class PluginFilterManagerTest extends TestCase
{
    public function test_filter_returns_original_value_without_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);
        $manager = new PluginFilterManager(
            $this->createMock(PluginServiceGatewayContract::class),
            $this->createMock(ApiTokenService::class),
            $this->createMock(PluginInstanceRegistry::class),
        );
        self::assertSame('original', $manager->apply('eduplugin', 'course-count', 'original'));
    }

    public function test_filter_uses_exact_registered_instance_and_delegation(): void
    {
        $user = new User();
        $user->id = 42;
        Auth::shouldReceive('user')->once()->andReturn($user);
        $registry = $this->createMock(PluginInstanceRegistry::class);
        $registry->expects(self::once())->method('routable')->with('eduplugin')->willReturn([
            'instance_id' => 'instance-edu-0001',
        ]);
        $tokens = $this->createMock(ApiTokenService::class);
        $tokens->expects(self::once())->method('issueDelegation')->willReturn('delegation-token');
        $tokens->expects(self::once())->method('revoke')->with('delegation-token');
        $gateway = $this->createMock(PluginServiceGatewayContract::class);
        $gateway->expects(self::once())->method('post')->with(
            'eduplugin', 'filters/apply',
            ['tag' => 'course-count', 'value' => 2, 'arguments' => []],
            'delegation-token', 'instance-edu-0001'
        )->willReturn(['value' => 3]);

        self::assertSame(3, (new PluginFilterManager($gateway, $tokens, $registry))->apply('eduplugin', 'course-count', 2));
    }
}
