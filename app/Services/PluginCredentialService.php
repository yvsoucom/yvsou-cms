<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use App\Security\PluginCredentialFileStore;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PluginCredentialService
{
    public function __construct(
        private readonly PluginRegistrationService $registrations,
        private readonly PluginCredentialFileStore $store,
    ) {}

    public function issue(array $identity, int $ttlSeconds = 300): array
    {
        if ($ttlSeconds < 10 || $ttlSeconds > 300
            || !isset($identity['id'], $identity['key_id'], $identity['scopes'])
            || !is_string($identity['id']) || !is_string($identity['key_id']) || !is_array($identity['scopes'])) {
            throw new InvalidArgumentException('Invalid plugin credential request.');
        }

        $plain = Str::random(80);
        $expiresAt = time() + $ttlSeconds;
        $this->store->put(hash('sha256', $plain), [
            'kind' => 'plugin_api_bearer',
            'registration_id' => $identity['id'],
            'key_id' => $identity['key_id'],
            'scopes' => array_values(array_filter($identity['scopes'], 'is_string')),
            'credential_generation' => (int) ($identity['credential_generation'] ?? 0),
            'expires_at' => $expiresAt,
        ]);

        return [
            'access_token' => $plain,
            'token_type' => 'Bearer',
            'expires_in' => $ttlSeconds,
            'scopes' => array_values(array_filter($identity['scopes'], 'is_string')),
        ];
    }

    public function resolve(string $plain): ?array
    {
        if ($plain === '' || strlen($plain) > 256) return null;
        try {
            $stored = $this->store->get(hash('sha256', $plain));
            if (!is_array($stored) || !in_array($stored['kind'] ?? 'plugin_api_bearer', ['plugin_api_bearer'], true)) return null;
            $identity = $this->registrations->enabledIdentity(
                (string) $stored['registration_id'],
                (string) $stored['key_id'],
            );
            if (!$identity
                || (int) ($stored['credential_generation'] ?? -1) !== (int) ($identity['credential_generation'] ?? 0)) {
                return null;
            }
            $scopes = array_values(array_intersect(
                $identity['scopes'],
                array_filter($stored['scopes'] ?? [], 'is_string'),
            ));
            return [
                'registration_id' => $identity['id'],
                'key_id' => $identity['key_id'],
                'namespace' => $identity['namespace'],
                'scopes' => $scopes,
            ];
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }
}
