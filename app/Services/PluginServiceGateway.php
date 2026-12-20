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
 * Calls only Core-registered plugin instances. Calls authenticate Core with a
 * per-instance client certificate and verify the plugin server against the
 * configured private CA. User delegation remains a separate, one-shot token.
 */
class PluginServiceGateway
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

        $tls = $this->clientTlsOptions($instance);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($delegationToken)
                ->connectTimeout(2)
                ->timeout(5)
                ->withOptions([
                    'allow_redirects' => false,
                    ...$tls,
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

    /**
     * Require an instance-specific client identity and private trust bundle.
     *
     * @param array<string, mixed> $instance
     * @return array{cert:string,ssl_key:string,verify:string}
     */
    private function clientTlsOptions(array $instance): array
    {
        $certificate = $this->readableAbsoluteFile($instance['client_cert'] ?? null);
        $privateKey = $this->readableAbsoluteFile($instance['client_key'] ?? null);
        $caBundle = $this->readableAbsoluteFile($instance['ca_bundle'] ?? null);

        // A client key must not be readable by group or other users on POSIX.
        // Operators should provision it as 0400 or 0600 in a protected secret mount.
        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = fileperms($privateKey);
            if ($permissions === false || ($permissions & 0077) !== 0) {
                throw new RuntimeException('Plugin client private key permissions are too broad.');
            }
        }

        return [
            'cert' => $certificate,
            'ssl_key' => $privateKey,
            'verify' => $caBundle,
        ];
    }

    private function readableAbsoluteFile(mixed $path): string
    {
        if (
            !is_string($path) ||
            $path === '' ||
            $path[0] !== DIRECTORY_SEPARATOR ||
            !is_file($path) ||
            !is_readable($path)
        ) {
            throw new RuntimeException('Plugin mTLS certificate, key, and CA bundle must be readable absolute files.');
        }

        return $path;
    }
}
