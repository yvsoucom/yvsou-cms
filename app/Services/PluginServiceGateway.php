<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Core-to-plugin REST gateway. Instance metadata comes only from PluginSupervisorManager. */
final class PluginServiceGateway implements PluginServiceGatewayContract
{
    private const MAX_RESPONSE_BYTES = 262144;

    public function __construct(private readonly PluginSupervisorManager $supervisor)
    {
    }

    /** @return array<string, mixed> */
    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $expectedInstanceId = null): array
    {
        if ($delegationToken === '') {
            throw new RuntimeException('A plugin-audience delegation token is required.');
        }
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            throw new RuntimeException('Invalid plugin identifier.');
        }
        if (!in_array($operation, ['shortcodes/render', 'filters/apply'], true)) {
            throw new RuntimeException('Unsupported plugin operation.');
        }

        $instance = $this->supervisor->getRunningInstance($plugin);
        if ($expectedInstanceId === null || !hash_equals($instance['instance_id'], $expectedInstanceId)) {
            throw new RuntimeException('Plugin delegation is not bound to the selected runtime instance.');
        }
        // The current Supervisor protocol deliberately exposes no endpoint or
        // mTLS file paths. Never fall back to config, .env, or plugin metadata.
        foreach (['endpoint', 'client_cert', 'client_key', 'ca_bundle'] as $field) {
            if (!isset($instance[$field]) || !is_string($instance[$field]) || $instance[$field] === '') {
                throw new RuntimeException('Plugin activation is blocked until Supervisor provides authenticated mTLS configuration.');
            }
        }

        $baseUrl = rtrim($instance['endpoint'], '/');
        $url = parse_url($baseUrl);
        if (
            !is_array($url) ||
            ($url['scheme'] ?? null) !== 'https' ||
            empty($url['host']) ||
            isset($url['user']) || isset($url['pass']) ||
            isset($url['query']) || isset($url['fragment'])
        ) {
            throw new RuntimeException('Plugin Supervisor returned an invalid HTTPS endpoint.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($delegationToken)
                ->connectTimeout(2)
                ->timeout(5)
                ->withOptions([
                    'allow_redirects' => false,
                    'cert' => $instance['client_cert'],
                    'ssl_key' => $instance['client_key'],
                    'verify' => $instance['ca_bundle'],
                ])
                ->post($baseUrl . '/api/v1/core/' . $operation, $payload);
        } catch (ConnectionException $exception) {
            report($exception);
            throw new RuntimeException('Plugin service is unavailable.', 0, $exception);
        }

        if (!$response->successful() || strlen($response->body()) > self::MAX_RESPONSE_BYTES) {
            throw new RuntimeException('Plugin service returned an invalid response.');
        }
        if (!str_contains(strtolower((string) $response->header('Content-Type')), 'application/json')) {
            throw new RuntimeException('Plugin service response must be JSON.');
        }

        $data = $response->json();
        if (!is_array($data)) {
            throw new RuntimeException('Plugin service returned malformed JSON.');
        }

        return $data;
    }
}
