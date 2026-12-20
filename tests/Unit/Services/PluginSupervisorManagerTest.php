<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginSupervisorManager;
use RuntimeException;
use Tests\TestCase;

final class PluginSupervisorManagerTest extends TestCase
{
    private string $directory;
    private string $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-supervisor-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
        $this->registry = $this->directory . '/instances.json';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_discovers_only_fresh_running_instances_from_supervisor_registry(): void
    {
        $this->writeRegistry([ $this->makeInstance('eduplugin', 'running') ]);

        $instance = (new PluginSupervisorManager($this->registry))->getRunningInstance('eduplugin');

        self::assertSame('eduplugin', $instance['plugin']);
        self::assertSame('instance-edu-0001', $instance['instance_id']);
    }

    public function test_multiple_running_instances_fail_closed_until_pool_routing_is_configured(): void
    {
        $first = $this->makeInstance('eduplugin', 'running');
        $second = $this->makeInstance('eduplugin', 'running');
        $second['instance_id'] = 'instance-edu-0002';
        $this->writeRegistry([$first, $second]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Multiple running instances require an explicit routing policy.');
        (new PluginSupervisorManager($this->registry))->getRunningInstance('eduplugin');
    }

    public function test_stopped_instance_is_not_discoverable(): void
    {
        $this->writeRegistry([ $this->makeInstance('eduplugin', 'stopped') ]);

        $this->expectException(RuntimeException::class);
        (new PluginSupervisorManager($this->registry))->getRunningInstance('eduplugin');
    }

    public function test_stale_supervisor_heartbeat_fails_closed(): void
    {
        $this->writeRegistry([ $this->makeInstance('eduplugin', 'running', time() - 60) ], time() - 60);

        $this->expectException(RuntimeException::class);
        (new PluginSupervisorManager($this->registry))->instances();
    }

    public function test_duplicate_instance_ids_are_rejected(): void
    {
        $instance = $this->makeInstance('eduplugin', 'running');
        $this->writeRegistry([$instance, $instance]);

        $this->expectException(RuntimeException::class);
        (new PluginSupervisorManager($this->registry))->instances();
    }

    private function makeInstance(string $plugin, string $status, ?int $heartbeat = null): array
    {
        $heartbeat ??= time();
        foreach (['cert.pem', 'key.pem', 'ca.pem'] as $name) {
            file_put_contents($this->directory . '/' . $name, 'test-fixture');
            chmod($this->directory . '/' . $name, $name === 'key.pem' ? 0600 : 0644);
        }

        return [
            'instance_id' => 'instance-edu-0001',
            'plugin' => $plugin,
            'status' => $status,
            'endpoint' => 'https://127.0.0.1:9443',
            'heartbeat_at' => $heartbeat,
            'client_cert' => $this->directory . '/cert.pem',
            'client_key' => $this->directory . '/key.pem',
            'ca_bundle' => $this->directory . '/ca.pem',
        ];
    }

    private function writeRegistry(array $instances, ?int $generatedAt = null): void
    {
        file_put_contents($this->registry, json_encode([
            'schema_version' => 1,
            'generated_at' => $generatedAt ?? time(),
            'instances' => $instances,
        ], JSON_THROW_ON_ERROR));
        chmod($this->registry, 0640);
    }
}
