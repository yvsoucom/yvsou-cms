<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\PluginFilterManager;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginSupervisorManager;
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
            $this->supervisor(),
        );
        self::assertSame('original', $manager->apply('eduplugin', 'course-card', 'original'));
    }

    public function test_namespaced_filter_is_dispatched_with_instance_bound_delegation(): void
    {
        $user = new User();
        $user->id = 42;
        Auth::shouldReceive('user')->once()->andReturn($user);

        $tokens = $this->createMock(ApiTokenService::class);
        $tokens->expects(self::once())->method('issueDelegation')
            ->with($user, 'eduplugin', ['filters.apply'], 'instance-edu-0001')
            ->willReturn('opaque-filter-token');
        $tokens->expects(self::once())->method('revoke')->with('opaque-filter-token');

        $gateway = $this->createMock(PluginServiceGatewayContract::class);
        $gateway->expects(self::once())->method('post')->with(
            'eduplugin',
            'filters/apply',
            ['tag' => 'course-count', 'value' => 2, 'arguments' => []],
            'opaque-filter-token',
            'instance-edu-0001'
        )->willReturn(['success' => true, 'value' => 3]);

        $manager = new PluginFilterManager($gateway, $tokens, $this->supervisor());
        self::assertSame(3, $manager->apply('eduplugin', 'course-count', 2));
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
