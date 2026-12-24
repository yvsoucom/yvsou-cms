<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PluginInstanceRegistry
{
    public function all(): array
    {
        return DB::table('plugin_instances')->orderBy('plugin')->orderBy('instance_id')->get([
            'plugin', 'instance_id', 'endpoint', 'version', 'enabled', 'status',
            'health_status', 'last_health_check_at', 'last_healthy_at',
            'last_latency_ms', 'last_error', 'created_at', 'updated_at',
        ])->map(fn ($row): array => (array) $row)->all();
    }

    public function find(string $plugin, string $instanceId): ?object
    {
        return DB::table('plugin_instances')
            ->where('plugin', $plugin)
            ->where('instance_id', $instanceId)
            ->first();
    }

    public function routable(string $plugin, ?string $expectedInstanceId = null): array
    {
        $query = DB::table('plugin_instances')
            ->where('plugin', $plugin)
            ->where('enabled', true)
            ->where('status', 'registered')
            ->where('health_status', 'healthy')
            ->where('last_healthy_at', '>=', now()->subSeconds(120));

        if ($expectedInstanceId !== null) {
            $query->where('instance_id', $expectedInstanceId);
        }

        $matches = $query->orderBy('instance_id')->get();
        if ($matches->count() !== 1) {
            throw new RuntimeException($matches->isEmpty()
                ? 'No enabled and healthy plugin instance is available.'
                : 'Multiple healthy plugin instances require an explicit routing policy.');
        }

        return (array) $matches->first();
    }

    public function recordHealth(string $plugin, string $instanceId, bool $healthy, ?int $latencyMs, ?string $error): void
    {
        $now = now();
        $values = [
            'health_status' => $healthy ? 'healthy' : 'unhealthy',
            'last_health_check_at' => $now,
            'last_latency_ms' => $latencyMs,
            'last_error' => $healthy ? null : mb_substr((string) $error, 0, 255),
            'updated_at' => $now,
        ];
        if ($healthy) {
            $values['last_healthy_at'] = $now;
        }

        DB::table('plugin_instances')
            ->where('plugin', $plugin)
            ->where('instance_id', $instanceId)
            ->update($values);
    }

    public function setEnabled(string $plugin, string $instanceId, bool $enabled): void
    {
        $updated = DB::table('plugin_instances')
            ->where('plugin', $plugin)
            ->where('instance_id', $instanceId)
            ->where('status', 'registered')
            ->update(['enabled' => $enabled, 'updated_at' => now()]);

        if ($updated !== 1) {
            throw new RuntimeException('Plugin instance was not found or is not eligible for configuration.');
        }
    }
}
