<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

final class PluginHealthChecker
{
    public function __construct(
        private readonly PluginInstanceRegistry $registry,
        private readonly PluginInstanceCredentialService $credentials,
    ) {
    }

    public function check(string $plugin, string $instanceId): bool
    {
        $instance = $this->registry->find($plugin, $instanceId);
        if ($instance === null || $instance->status !== 'registered') {
            return false;
        }

        $started = microtime(true);
        try {
            $secret = $this->credentials->secretFor($plugin, $instanceId);
            $response = Http::acceptJson()->withHeaders([
                'X-Plugin-Instance-ID' => $instanceId,
                'X-Plugin-Instance-Secret' => $secret,
            ])->connectTimeout(2)->timeout(4)->withOptions([
                'allow_redirects' => false,
                'verify' => true,
            ])->get(rtrim($instance->endpoint, '/') . '/api/v1/health');

            $latency = (int) round((microtime(true) - $started) * 1000);
            $data = $response->json();
            $healthy = $response->successful()
                && strlen($response->body()) <= 8192
                && is_array($data)
                && ($data['status'] ?? null) === 'ok'
                && ($data['plugin'] ?? null) === $plugin
                && ($data['instance_id'] ?? null) === $instanceId;

            $this->registry->recordHealth($plugin, $instanceId, $healthy, $latency,
                $healthy ? null : 'Health endpoint returned an invalid identity or status.');
            return $healthy;
        } catch (Throwable $exception) {
            report($exception);
            $latency = (int) round((microtime(true) - $started) * 1000);
            $this->registry->recordHealth($plugin, $instanceId, false, $latency, 'Health check failed.');
            return false;
        }
    }

    public function checkAll(): array
    {
        $results = ['healthy' => 0, 'unhealthy' => 0];
        foreach ($this->registry->all() as $instance) {
            if ($instance['status'] !== 'registered') {
                continue;
            }
            $this->check($instance['plugin'], $instance['instance_id'])
                ? $results['healthy']++
                : $results['unhealthy']++;
        }
        return $results;
    }
}
