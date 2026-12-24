<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class PluginHealthChecker
{
    public function check(string $plugin): bool
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)) return false;
        return (bool) Cache::remember('plugin-health:' . $plugin, (int) config('plugins.health_cache_seconds', 30), function () use ($plugin): bool {
            $base = config("plugins.services.{$plugin}");
            if (!is_string($base) || !$this->validBaseUrl($base)) return false;
            try {
                $response = Http::acceptJson()->connectTimeout(2)->timeout(3)
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->get(rtrim($base, '/') . config('plugins.health_path'));
                $data = $response->json();
                return $response->successful() && strlen($response->body()) <= 8192
                    && is_array($data) && ($data['status'] ?? null) === 'ok'
                    && (!isset($data['plugin']) || $data['plugin'] === $plugin);
            } catch (Throwable $e) {
                report($e); return false;
            }
        });
    }

    public function checkAll(): array
    {
        $result = ['healthy' => 0, 'unhealthy' => 0];
        foreach (array_keys((array) config('plugins.services', [])) as $plugin) {
            $this->check((string) $plugin) ? $result['healthy']++ : $result['unhealthy']++;
        }
        return $result;
    }

    private function validBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return false;
        return in_array(strtolower($parts['host']), array_map('strtolower', (array) config('remote_api.allowed_hosts', [])), true);
    }
}
