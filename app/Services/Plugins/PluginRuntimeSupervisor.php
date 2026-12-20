<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class PluginRuntimeSupervisor
{
    public function __construct(
        private readonly PluginRuntimeDriver $driver,
        private readonly PluginHealthChecker $healthChecker,
    )
    {
    }

    public function register(string $pluginId, ?string $baseUrl = null): void
    {
        $this->assertPluginId($pluginId);

        $query = DB::table('plugin_instances')->where('plugin_id', $pluginId);

        if ($query->exists()) {
            $query->update(['base_url' => $baseUrl, 'updated_at' => now()]);
            return;
        }

        DB::table('plugin_instances')->insert([
            'plugin_id' => $pluginId,
            'runtime_driver' => 'systemd',
            'desired_state' => 'stopped',
            'observed_state' => 'unknown',
            'base_url' => $baseUrl,
            'last_error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function start(string $pluginId): array
    {
        $instance = $this->instance($pluginId);
        $this->assertRuntimeEnabled($pluginId);

        DB::table('plugin_instances')->where('plugin_id', $pluginId)->update([
            'desired_state' => 'running',
            'last_error' => null,
            'updated_at' => now(),
        ]);

        try {
            $this->driver->start($pluginId);
            return $this->refresh($pluginId);
        } catch (Throwable $exception) {
            $this->recordFailure($pluginId, $exception);
            throw new RuntimeException('Plugin runtime could not be started.');
        }
    }

    public function stop(string $pluginId): array
    {
        $this->instance($pluginId);
        $this->assertRuntimeEnabled($pluginId);

        DB::table('plugin_instances')->where('plugin_id', $pluginId)->update([
            'desired_state' => 'stopped',
            'last_error' => null,
            'updated_at' => now(),
        ]);

        try {
            $this->driver->stop($pluginId);
            return $this->refresh($pluginId);
        } catch (Throwable $exception) {
            $this->recordFailure($pluginId, $exception);
            throw new RuntimeException('Plugin runtime could not be stopped.');
        }
    }

    public function refresh(string $pluginId): array
    {
        $instance = $this->instance($pluginId);
        $status = $this->driver->status($pluginId);
        $active = $status['active_state'] === 'active';
        $healthOk = $active && $this->healthChecker->isHealthy($instance->base_url);
        $observed = $active
            ? ($healthOk ? 'healthy' : 'unhealthy')
            : ($status['active_state'] === 'inactive' ? 'stopped' : 'failed');

        DB::table('plugin_instances')->where('plugin_id', $pluginId)->update([
            'observed_state' => $observed,
            'health_checked_at' => $active ? now() : null,
            'updated_at' => now(),
        ]);

        return $status + ['observed_state' => $observed, 'health_ok' => $healthOk];
    }

    /**
     * Re-probe the runtime before allowing Core to issue traffic credentials.
     * This is a fail-closed readiness check, not a substitute for request-time
     * authorization or gateway isolation.
     */
    public function isReadyForTraffic(string $pluginId): bool
    {
        if (!config('plugin_runtime.enabled', false)
            || !in_array($pluginId, config('plugin_runtime.allowed_plugins', []), true)
        ) {
            return false;
        }

        $instance = $this->instance($pluginId);
        if ($instance->desired_state !== 'running') {
            return false;
        }

        $status = $this->refresh($pluginId);
        $current = $this->instance($pluginId);

        return $current->desired_state === 'running'
            && ($status['observed_state'] ?? null) === 'healthy';
    }

    private function instance(string $pluginId): object
    {
        $this->assertPluginId($pluginId);
        $instance = DB::table('plugin_instances')->where('plugin_id', $pluginId)->first();

        if ($instance === null) {
            throw new RuntimeException('Plugin instance is not registered.');
        }

        return $instance;
    }

    private function assertRuntimeEnabled(string $pluginId): void
    {
        if (! config('plugin_runtime.enabled', false)) {
            throw new RuntimeException('Plugin runtime supervisor is disabled.');
        }

        if (! in_array($pluginId, config('plugin_runtime.allowed_plugins', []), true)) {
            throw new RuntimeException('Plugin is not allowlisted for runtime control.');
        }
    }

    private function assertPluginId(string $pluginId): void
    {
        if (! preg_match('/\A[a-z][a-z0-9-]{1,62}\z/D', $pluginId)) {
            throw new RuntimeException('Invalid plugin identifier.');
        }
    }

    private function recordFailure(string $pluginId, Throwable $exception): void
    {
        // Do not persist command output, environment, credentials, or exception
        // messages: systemd diagnostics can contain sensitive host details.
        DB::table('plugin_instances')->where('plugin_id', $pluginId)->update([
            'observed_state' => 'failed',
            'last_error' => class_basename($exception),
            'updated_at' => now(),
        ]);
    }
}
