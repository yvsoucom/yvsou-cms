<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginServiceGateway;
use App\Services\PluginSupervisorManager;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PluginSupervisorManager::class, new PluginSupervisorManager(
            fn (array $request): array => $this->supervisorResponse($request, 'running')
        ));
    }

    public function test_gateway_fails_closed_until_supervisor_provides_authenticated_mtls_configuration(): void
    {
        Http::fake();

        try {
            app(PluginServiceGateway::class)->post(
                'eduplugin',
                'shortcodes/render',
                ['tag' => 'course-list', 'attributes' => []],
                'short-lived-plugin-audience-token',
                'instance-edu-0001',
            );
            self::fail('Expected plugin activation to remain blocked.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Plugin activation is blocked until Supervisor provides authenticated mTLS configuration.',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_gateway_fails_closed_when_no_running_instance_exists(): void
    {
        $this->app->instance(PluginSupervisorManager::class, new PluginSupervisorManager(
            fn (array $request): array => $this->supervisorResponse($request, 'stopped')
        ));

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], 'delegation-token');
    }

    public function test_gateway_rejects_missing_delegation_token_before_supervisor_lookup(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], '');
    }

    private function supervisorResponse(array $request, string $status): array
    {
        return [
            'protocol_version' => 1,
            'request_id' => $request['request_id'],
            'status' => 'ok',
            'code' => 'ok',
            'data' => [
                'generation' => 1,
                'updated_at' => time(),
                'instances' => [[
                    'instance_id' => 'instance-edu-0001',
                    'plugin' => 'eduplugin',
                    'status' => $status,
                    'heartbeat_at' => time(),
                ]],
            ],
        ];
    }
}
