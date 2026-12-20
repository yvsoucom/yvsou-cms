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

/**
 * Calls only Core-registered plugin instances. Callers must supply a short-lived
 * token minted specifically for the target plugin; Core user tokens and service
 * credentials are deliberately not substituted. Delegation tokens are one-shot
 * and are revoked by the caller immediately after the plugin response.
 */
final class PluginServiceGateway
{
    private const MAX_RESPONSE_BYTES = 262144;

    /**
     * @return array<string, mixed>
     */
    public function post(string $plugin, string $operation, array $payload, string $delegationToken): array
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

        $instance = config("plugins.instances.{$plugin}");
        if (!is_array($instance) || ($instance['enabled'] ?? false) !== true) {
            throw new RuntimeException('Plugin is not enabled or has no registered instance.');
        }

        $baseUrl = rtrim((string) ($instance['base_url'] ?? ''), '/');
        $parts = parse_url($baseUrl);
        if (
            !$parts ||
            !isset($parts['scheme'], $parts['host']) ||
            $parts['scheme'] !== 'https' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['query']) ||
            isset($parts['fragment'])
        ) {
            throw new RuntimeException('Plugin instance URL must be a trusted HTTPS origin.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($delegationToken)
                ->connectTimeout(2)
                ->timeout(5)
                ->withOptions(['allow_redirects' => false])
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
