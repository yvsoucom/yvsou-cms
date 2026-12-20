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
    public function test_discovers_only_fresh_running_instances_from_supervisor_ipc(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response($request, [
            $this->makeInstance('eduplugin', 'running'),
        ]));

        $instance = $manager->getRunningInstance('eduplugin');

        self::assertSame('eduplugin', $instance['plugin']);
        self::assertSame('instance-edu-0001', $instance['instance_id']);
        self::assertArrayNotHasKey('endpoint', $instance);
        self::assertArrayNotHasKey('client_key', $instance);
    }

    public function test_requests_only_read_only_list_operation(): void
    {
        $manager = new PluginSupervisorManager(function (array $request): array {
            self::assertSame(1, $request['protocol_version']);
            self::assertSame('list', $request['operation']);
            self::assertStringStartsWith('core-', $request['request_id']);
            self::assertStringStartsWith('read-', $request['idempotency_key']);

            return $this->response($request, []);
        });

        self::assertSame([], $manager->instances());
    }

    public function test_reuses_the_validated_snapshot_within_the_same_request_scope(): void
    {
        $calls = 0;
        $manager = new PluginSupervisorManager(function (array $request) use (&$calls): array {
            $calls++;

            return $this->response($request, [
                $this->makeInstance('eduplugin', 'running'),
            ]);
        });

        $manager->instances();
        $manager->getRunningInstance('eduplugin');

        self::assertSame(1, $calls);
    }

    public function test_multiple_running_instances_fail_closed_until_pool_routing_is_configured(): void
    {
        $first = $this->makeInstance('eduplugin', 'running');
        $second = $this->makeInstance('eduplugin', 'running');
        $second['instance_id'] = 'instance-edu-0002';
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response($request, [$first, $second]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Multiple running instances require an explicit routing policy.');
        $manager->getRunningInstance('eduplugin');
    }

    public function test_stopped_instance_is_not_discoverable(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response($request, [
            $this->makeInstance('eduplugin', 'stopped'),
        ]));

        $this->expectException(RuntimeException::class);
        $manager->getRunningInstance('eduplugin');
    }

    public function test_stale_supervisor_snapshot_fails_closed(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response(
            $request,
            [],
            time() - 2 * 90
        ));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Plugin Supervisor runtime snapshot is stale.');
        $manager->instances();
    }

    public function test_duplicate_instance_ids_are_rejected(): void
    {
        $instance = $this->makeInstance('eduplugin', 'running');
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response($request, [$instance, $instance]));

        $this->expectException(RuntimeException::class);
        $manager->instances();
    }

    public function test_response_request_id_must_match_the_request(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => [
            'protocol_version' => 1,
            'request_id' => 'unrelated-request',
            'status' => 'ok',
            'code' => 'ok',
            'data' => ['generation' => 1, 'updated_at' => time(), 'instances' => []],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Plugin Supervisor returned an invalid runtime snapshot.');
        $manager->instances();
    }

    public function test_invalid_supervisor_envelope_is_rejected(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => [
            'protocol_version' => 2,
            'request_id' => $request['request_id'],
            'status' => 'ok',
            'code' => 'ok',
            'data' => ['generation' => 1, 'updated_at' => time(), 'instances' => []],
        ]);

        $this->expectException(RuntimeException::class);
        $manager->instances();
    }

    public function test_stale_instance_is_not_discoverable_as_running(): void
    {
        $manager = new PluginSupervisorManager(fn (array $request): array => $this->response($request, [
            $this->makeInstance('eduplugin', 'stale'),
        ]));

        $this->expectException(RuntimeException::class);
        $manager->getRunningInstance('eduplugin');
    }

    private function makeInstance(string $plugin, string $status, ?int $heartbeat = null): array
    {
        return [
            'instance_id' => 'instance-edu-0001',
            'plugin' => $plugin,
            'status' => $status,
            'heartbeat_at' => $heartbeat ?? time(),
        ];
    }

    private function response(array $request, array $instances, ?int $updatedAt = null): array
    {
        return [
            'protocol_version' => 1,
            'request_id' => $request['request_id'],
            'status' => 'ok',
            'code' => 'ok',
            'data' => [
                'generation' => 1,
                'updated_at' => $updatedAt ?? time(),
                'instances' => $instances,
            ],
        ];
    }
}
