<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PluginServiceGateway implements PluginServiceGatewayContract
{
    private const MAX_RESPONSE_BYTES = 262144;

    public function __construct(
        private readonly PluginInstanceRegistry $registry,
        private readonly PluginInstanceCredentialService $credentials,
    ) {
    }

    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $expectedInstanceId = null): array
    {
        if ($delegationToken === '' || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)
            || !in_array($operation, ['shortcodes/render', 'filters/apply'], true)) {
            throw new RuntimeException('Invalid plugin request.');
        }
        if ($expectedInstanceId === null) {
            throw new RuntimeException('An exact plugin instance ID is required.');
        }

        $instance = $this->registry->routable($plugin, $expectedInstanceId);
        $secret = $this->credentials->secretFor($plugin, $expectedInstanceId);
        $baseUrl = rtrim((string) $instance['endpoint'], '/');

        try {
            $response = Http::acceptJson()->asJson()->withToken($delegationToken)->withHeaders([
                'X-Plugin-Instance-ID' => $expectedInstanceId,
                'X-Plugin-Instance-Secret' => $secret,
            ])->connectTimeout(2)->timeout(5)->withOptions([
                'allow_redirects' => false,
                'verify' => true,
            ])->post($baseUrl . '/api/v1/core/' . $operation, $payload);
        } catch (ConnectionException $exception) {
            report($exception);
            throw new RuntimeException('Plugin service is unavailable.', 0, $exception);
        }

        if (!$response->successful() || strlen($response->body()) > self::MAX_RESPONSE_BYTES
            || !str_contains(strtolower((string) $response->header('Content-Type')), 'application/json')) {
            throw new RuntimeException('Plugin service returned an invalid response.');
        }
        $data = $response->json();
        if (!is_array($data)) {
            throw new RuntimeException('Plugin service returned malformed JSON.');
        }
        return $data;
    }
}
