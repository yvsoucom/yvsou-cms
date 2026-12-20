<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

use App\Models\User;
use RuntimeException;

final class DelegatedCredentialIssuer
{
    public function issue(User $user, string $pluginId): string
    {
        if (!extension_loaded('sodium')) {
            throw new RuntimeException('The Sodium extension is required for delegated credentials.');
        }
        if (!config('plugin_delegation.enabled', false)) {
            throw new RuntimeException('Plugin delegated credentials are disabled.');
        }
        if (preg_match('/\A[a-z][a-z0-9-]{1,62}\z/D', $pluginId) !== 1) {
            throw new RuntimeException('Invalid plugin identifier.');
        }

        $scopes = config('plugin_delegation.plugin_scopes', [])[$pluginId] ?? null;
        if (!is_array($scopes) || $scopes === []) {
            throw new RuntimeException('No delegated scopes are configured for this plugin.');
        }

        $issuer = (string) config('plugin_delegation.issuer', '');
        $kid = (string) config('plugin_delegation.active_kid', '');
        if ($issuer === '' || $kid === '') {
            throw new RuntimeException('Delegated credential signing is not configured.');
        }

        $ttl = (int) config('plugin_delegation.ttl_seconds', 90);
        if ($ttl < 1 || $ttl > 120) {
            throw new RuntimeException('Delegated credential lifetime must be between 1 and 120 seconds.');
        }

        $subject = (string) $user->getAuthIdentifier();
        if (!$user->exists || $subject === '') {
            throw new RuntimeException('A persisted Core user is required for delegated credentials.');
        }

        $secret = base64_decode((string) config('plugin_delegation.private_key', ''), true);
        if ($secret === false) {
            throw new RuntimeException('Delegated credential signing is not configured.');
        }
        if (strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            sodium_memzero($secret);
            throw new RuntimeException('Delegated credential signing is not configured.');
        }

        try {
            $validScopes = array_values(array_unique(array_filter(
                $scopes,
                static fn ($scope): bool => is_string($scope)
                    && preg_match('/\A[a-z][a-z0-9_.:-]{0,63}\z/D', $scope) === 1
            )));
            if ($validScopes === []) {
                throw new RuntimeException('No valid delegated scopes are configured for this plugin.');
            }

            $now = time();
            $claims = [
                'typ' => 'plugin_delegation',
                'iss' => $issuer,
                'aud' => $pluginId,
                'sub' => $subject,
                'iat' => $now,
                'nbf' => $now,
                'exp' => $now + $ttl,
                'jti' => bin2hex(random_bytes(16)),
                'scope' => $validScopes,
                'kid' => $kid,
            ];

            $payload = self::base64UrlEncode(json_encode(
                $claims,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            ));
            $signature = sodium_crypto_sign_detached($payload, $secret);

            return $payload . '.' . self::base64UrlEncode($signature);
        } finally {
            sodium_memzero($secret);
        }
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
