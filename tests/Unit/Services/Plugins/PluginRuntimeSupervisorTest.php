<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\PluginHealthChecker;
use App\Services\Plugins\PluginRuntimeDriver;
use App\Services\Plugins\PluginRuntimeSupervisor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PluginRuntimeSupervisorTest extends TestCase
{
    use RefreshDatabase;

    public function test_systemd_active_process_is_healthy_only_after_successful_http_probe(): void
    {
        DB::table('plugin_instances')->insert([
            'plugin_id' => 'eduplugin',
            'runtime_driver' => 'systemd',
            'desired_state' => 'running',
            'observed_state' => 'unknown',
            'base_url' => 'http://127.0.0.1:9010',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $driver = $this->mock(PluginRuntimeDriver::class);
        $driver->shouldReceive('status')->once()->with('eduplugin')->andReturn([
            'active_state' => 'active',
            'sub_state' => 'running',
            'main_pid' => 1234,
            'result' => 'success',
        ]);

        $health = $this->mock(PluginHealthChecker::class);
        $health->shouldReceive('isHealthy')->once()->with('http://127.0.0.1:9010')->andReturn(true);

        $result = (new PluginRuntimeSupervisor($driver, $health))->refresh('eduplugin');

        self::assertSame('healthy', $result['observed_state']);
        self::assertTrue($result['health_ok']);
        self::assertSame('healthy', DB::table('plugin_instances')->where('plugin_id', 'eduplugin')->value('observed_state'));
    }

    public function test_active_but_unhealthy_process_is_not_reported_healthy(): void
    {
        DB::table('plugin_instances')->insert([
            'plugin_id' => 'moneyplugin',
            'runtime_driver' => 'systemd',
            'desired_state' => 'running',
            'observed_state' => 'unknown',
            'base_url' => 'http://127.0.0.1:9011',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $driver = $this->mock(PluginRuntimeDriver::class);
        $driver->shouldReceive('status')->once()->with('moneyplugin')->andReturn([
            'active_state' => 'active',
            'sub_state' => 'running',
            'main_pid' => 1235,
            'result' => 'success',
        ]);

        $health = $this->mock(PluginHealthChecker::class);
        $health->shouldReceive('isHealthy')->once()->with('http://127.0.0.1:9011')->andReturn(false);

        $result = (new PluginRuntimeSupervisor($driver, $health))->refresh('moneyplugin');

        self::assertSame('unhealthy', $result['observed_state']);
        self::assertFalse($result['health_ok']);
        self::assertSame('unhealthy', DB::table('plugin_instances')->where('plugin_id', 'moneyplugin')->value('observed_state'));
    }
}
