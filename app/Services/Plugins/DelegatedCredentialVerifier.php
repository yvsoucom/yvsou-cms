<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

final class DelegatedCredentialVerifier
{
    /**
     * @return array<string, mixed>|null
     */
    public function verify(string $token, string $expectedPluginId, ?string $requiredScope = null): ?array
    {
        if (!config('plugin_delegation.enabled', false)) {
            return null;
        }
        if (!extension_loaded('sodium')) {
            return null;
        }
        if (preg_match('/\A[a-z][a-z0-9-]{1,62}\z/D', $expectedPluginId) !== 1) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $claimsJson = self::base64UrlDecode($parts[0]);
        $signature = self::base64UrlDecode($parts[1]);
        if ($claimsJson === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }
        try {
            $claims = json_decode($claimsJson, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($claims) || array_is_list($claims)) {
            return null;
        }

        $kid = $claims['kid'] ?? null;
        $keys = config('plugin_delegation.public_keys', []);
        $encodedKey = is_string($kid) ? ($keys[$kid] ?? null) : null;
        $publicKey = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        if (!sodium_crypto_sign_verify_detached($signature, $parts[0], $publicKey)) {
            return null;
        }

        $now = time();
        $issuer = (string) config('plugin_delegation.issuer', '');
        if (
            ($claims['typ'] ?? null) !== 'plugin_delegation'
            || $issuer === '' || ($claims['iss'] ?? null) !== $issuer
            || ($claims['aud'] ?? null) !== $expectedPluginId
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === ''
            || !is_int($claims['iat'] ?? null) || !is_int($claims['nbf'] ?? null) || !is_int($claims['exp'] ?? null)
            || $claims['iat'] > $now + 5 || $claims['nbf'] > $now + 5 || $claims['exp'] <= $now
            || $claims['exp'] <= $claims['iat'] || ($claims['exp'] - $claims['iat']) > 120
            || !is_string($claims['jti'] ?? null) || preg_match('/\A[a-f0-9]{32}\z/D', $claims['jti']) !== 1
            || !is_array($claims['scope'] ?? null) || $claims['scope'] === []
        ) {
            return null;
        }
        foreach ($claims['scope'] as $scope) {
            if (!is_string($scope) || preg_match('/\A[a-z][a-z0-9_.:-]{0,63}\z/D', $scope) !== 1) {
                return null;
            }
        }
        if ($requiredScope !== null && !in_array($requiredScope, $claims['scope'], true)) {
            return null;
        }

        return $claims;
    }

    private static function base64UrlDecode(string $value): ?string
    {
        if ($value === '' || preg_match('/\A[A-Za-z0-9_-]+\z/D', $value) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }
}
