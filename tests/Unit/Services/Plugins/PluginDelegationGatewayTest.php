<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Models\User;
use App\Services\Plugins\DelegatedCredentialVerifier;
use App\Services\Plugins\PluginDelegationGateway;
use App\Services\Plugins\PluginHealthChecker;
use App\Services\Plugins\PluginRuntimeDriver;
use App\Services\Plugins\PluginRuntimeSupervisor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class PluginDelegationGatewayTest extends TestCase
{
    use RefreshDatabase;

    private string $publicKey;
    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();

        $pair = sodium_crypto_sign_keypair();
        $this->publicKey = sodium_crypto_sign_publickey($pair);
        $this->secretKey = sodium_crypto_sign_secretkey($pair);

        config([
            'plugin_runtime.enabled' => true,
            'plugin_runtime.allowed_plugins' => ['eduplugin'],
            'plugin_delegation.enabled' => true,
            'plugin_delegation.issuer' => 'https://core.example.test',
            'plugin_delegation.active_kid' => 'gateway-test-key',
            'plugin_delegation.private_key' => base64_encode($this->secretKey),
            'plugin_delegation.public_keys' => ['gateway-test-key' => base64_encode($this->publicKey)],
            'plugin_delegation.ttl_seconds' => 90,
            'plugin_delegation.plugin_scopes' => ['eduplugin' => ['courses.read']],
        ]);

        DB::table('plugin_instances')->insert([
            'plugin_id' => 'eduplugin',
            'runtime_driver' => 'systemd',
            'desired_state' => 'running',
            'observed_state' => 'unknown',
            'base_url' => 'http://127.0.0.1:9010',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_it_issues_only_after_a_fresh_healthy_runtime_check(): void
    {
        $driver = $this->mock(PluginRuntimeDriver::class);
        $driver->shouldReceive('status')->once()->with('eduplugin')->andReturn([
            'active_state' => 'active',
            'sub_state' => 'running',
            'main_pid' => 1234,
            'result' => 'success',
        ]);
        $health = $this->mock(PluginHealthChecker::class);
        $health->shouldReceive('isHealthy')->once()->with('http://127.0.0.1:9010')->andReturn(true);

        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;

        $token = (new PluginDelegationGateway(
            new PluginRuntimeSupervisor($driver, $health),
            app(\App\Services\Plugins\DelegatedCredentialIssuer::class),
        ))->issue($user, 'eduplugin');

        $claims = app(DelegatedCredentialVerifier::class)->verify($token, 'eduplugin', 'courses.read');
        self::assertIsArray($claims);
        self::assertSame('42', $claims['sub']);
    }

    public function test_it_does_not_issue_when_runtime_health_check_fails(): void
    {
        $driver = $this->mock(PluginRuntimeDriver::class);
        $driver->shouldReceive('status')->once()->with('eduplugin')->andReturn([
            'active_state' => 'active',
            'sub_state' => 'running',
            'main_pid' => 1234,
            'result' => 'success',
        ]);
        $health = $this->mock(PluginHealthChecker::class);
        $health->shouldReceive('isHealthy')->once()->with('http://127.0.0.1:9010')->andReturn(false);

        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;

        $this->expectException(RuntimeException::class);
        (new PluginDelegationGateway(
            new PluginRuntimeSupervisor($driver, $health),
            app(\App\Services\Plugins\DelegatedCredentialIssuer::class),
        ))->issue($user, 'eduplugin');
    }

    public function test_it_does_not_issue_when_runtime_supervisor_is_disabled(): void
    {
        config(['plugin_runtime.enabled' => false]);
        $driver = $this->mock(PluginRuntimeDriver::class);
        $driver->shouldNotReceive('status');
        $health = $this->mock(PluginHealthChecker::class);
        $health->shouldNotReceive('isHealthy');

        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;

        $this->expectException(RuntimeException::class);
        (new PluginDelegationGateway(
            new PluginRuntimeSupervisor($driver, $health),
            app(\App\Services\Plugins\DelegatedCredentialIssuer::class),
        ))->issue($user, 'eduplugin');
    }
}
