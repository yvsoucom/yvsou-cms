<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\SystemdUserPluginProcessBackend;
use RuntimeException;
use Tests\TestCase;

final class SystemdUserPluginProcessBackendTest extends TestCase
{
    public function test_start_uses_only_the_fixed_user_unit_and_validated_instance_id(): void
    {
        $commands = [];
        $backend = new SystemdUserPluginProcessBackend(function (array $command, float $timeout) use (&$commands): array {
            $commands[] = [$command, $timeout];

            return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
        });

        $backend->start('edu-instance-01');

        self::assertSame([
            '/usr/bin/systemctl',
            '--user',
            'start',
            '--no-block',
            'yvsou-plugin@edu-instance-01.service',
        ], $commands[0][0]);
        self::assertSame(5.0, $commands[0][1]);
    }

    public function test_stop_and_restart_use_the_same_fixed_unit_namespace(): void
    {
        $commands = [];
        $backend = new SystemdUserPluginProcessBackend(function (array $command) use (&$commands): array {
            $commands[] = $command;

            return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
        });

        $backend->stop('money-instance-02');
        $backend->restart('money-instance-02');

        self::assertSame('stop', $commands[0][2]);
        self::assertSame('yvsou-plugin@money-instance-02.service', $commands[0][4]);
        self::assertSame('restart', $commands[1][2]);
        self::assertSame('yvsou-plugin@money-instance-02.service', $commands[1][4]);
    }

    public function test_rejects_invalid_instance_ids_before_running_a_command(): void
    {
        $called = false;
        $backend = new SystemdUserPluginProcessBackend(function () use (&$called): array {
            $called = true;

            return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
        });

        $this->expectException(RuntimeException::class);
        try {
            $backend->start('../untrusted');
        } finally {
            self::assertFalse($called);
        }
    }

    public function test_status_requires_and_returns_only_expected_properties(): void
    {
        $backend = new SystemdUserPluginProcessBackend(fn (): array => [
            'exit_code' => 0,
            'stdout' => "LoadState=loaded\nActiveState=active\nSubState=running\n",
            'stderr' => '',
        ]);

        self::assertSame([
            'load_state' => 'loaded',
            'active_state' => 'active',
            'sub_state' => 'running',
            'running' => true,
        ], $backend->status('edu-instance-01'));
    }

    public function test_status_rejects_unexpected_properties(): void
    {
        $backend = new SystemdUserPluginProcessBackend(fn (): array => [
            'exit_code' => 0,
            'stdout' => "LoadState=loaded\nActiveState=active\nSubState=running\nEnvironment=SECRET=value\n",
            'stderr' => '',
        ]);

        $this->expectException(RuntimeException::class);
        $backend->status('edu-instance-01');
    }

    public function test_nonzero_systemd_exit_is_reported_as_failure(): void
    {
        $backend = new SystemdUserPluginProcessBackend(fn (): array => [
            'exit_code' => 1,
            'stdout' => '',
            'stderr' => 'not authorized',
        ]);

        $this->expectException(RuntimeException::class);
        $backend->start('edu-instance-01');
    }

    public function test_systemctl_path_must_be_absolute_and_fixed_by_basename(): void
    {
        $this->expectException(RuntimeException::class);
        new SystemdUserPluginProcessBackend(null, 'systemctl');
    }
}
