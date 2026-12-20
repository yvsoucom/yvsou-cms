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
    private string $directory;
    private string $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-plugin-gateway-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
        $this->registry = $this->directory . '/instances.json';

        foreach (['client.crt', 'client.key', 'plugin-ca.crt'] as $name) {
            file_put_contents($this->directory . '/' . $name, 'test-only-placeholder');
            chmod($this->directory . '/' . $name, $name === 'client.key' ? 0600 : 0644);
        }

        $this->writeRegistry();
        $this->app->instance(PluginSupervisorManager::class, new PluginSupervisorManager($this->registry));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_gateway_posts_with_supervisor_instance_mtls_and_delegation_token(): void
    {
        Http::fake([
            'edu.example.test/api/v1/core/shortcodes/render' => Http::response(
                ['html' => '<p>Course list</p>'],
                200,
                ['Content-Type' => 'application/json'],
            ),
        ]);

        $result = app(PluginServiceGateway::class)->post(
            'eduplugin',
            'shortcodes/render',
            ['tag' => 'course-list', 'attributes' => []],
            'short-lived-plugin-audience-token',
        );

        self::assertSame(['html' => '<p>Course list</p>'], $result);
        Http::assertSent(fn ($request): bool =>
            $request->hasHeader('Authorization', 'Bearer short-lived-plugin-audience-token')
            && $request->url() === 'https://edu.example.test/api/v1/core/shortcodes/render'
        );
    }

    public function test_gateway_fails_closed_when_no_running_instance_exists(): void
    {
        $this->writeRegistry('stopped');

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], 'delegation-token');
    }

    public function test_gateway_rejects_missing_delegation_token_before_network_call(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], '');
    }

    public function test_gateway_fails_closed_when_supervisor_heartbeat_is_stale(): void
    {
        $this->writeRegistry('running', time() - 60);

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], 'delegation-token');
    }

    private function writeRegistry(string $status = 'running', ?int $heartbeat = null): void
    {
        $heartbeat ??= time();
        file_put_contents($this->registry, json_encode([
            'schema_version' => 1,
            'generated_at' => $heartbeat,
            'instances' => [[
                'instance_id' => 'instance-edu-0001',
                'plugin' => 'eduplugin',
                'status' => $status,
                'endpoint' => 'https://edu.example.test',
                'heartbeat_at' => $heartbeat,
                'client_cert' => $this->directory . '/client.crt',
                'client_key' => $this->directory . '/client.key',
                'ca_bundle' => $this->directory . '/plugin-ca.crt',
            ]],
        ], JSON_THROW_ON_ERROR));
        chmod($this->registry, 0640);
    }
}
