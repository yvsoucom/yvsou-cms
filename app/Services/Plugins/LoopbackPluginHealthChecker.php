<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Support\Facades\Http;
use Throwable;

final class LoopbackPluginHealthChecker implements PluginHealthChecker
{
    public function isHealthy(?string $baseUrl): bool
    {
        $url = $this->validatedHealthUrl($baseUrl);
        if ($url === null) {
            return false;
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(1)
                ->timeout(2)
                ->withOptions(['allow_redirects' => false])
                ->get($url);

            if ($response->status() !== 200 || ! $response->json()) {
                return false;
            }

            return $response->json('status') === 'ok';
        } catch (Throwable) {
            return false;
        }
    }

    private function validatedHealthUrl(?string $baseUrl): ?string
    {
        if ($baseUrl === null || $baseUrl === '' || strlen($baseUrl) > 512) {
            return null;
        }

        $parts = parse_url($baseUrl);
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'http'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['path']) && $parts['path'] !== ''
        ) {
            return null;
        }

        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $packed = @inet_pton($host);
        if ($packed === false || ! $this->isLoopbackAddress($packed)) {
            return null;
        }

        $port = $parts['port'] ?? null;
        if ($port !== null && ($port < 1 || $port > 65535)) {
            return null;
        }

        $authority = str_contains($host, ':') ? '['.$host.']' : $host;
        if ($port !== null) {
            $authority .= ':'.$port;
        }

        return 'http://'.$authority.'/health';
    }

    private function isLoopbackAddress(string $packed): bool
    {
        if (strlen($packed) === 4) {
            return ord($packed[0]) === 127;
        }

        return strlen($packed) === 16
            && $packed === str_repeat("\0", 15)."\1";
    }
}
