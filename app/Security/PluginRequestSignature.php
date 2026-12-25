<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\\Security;

use InvalidArgumentException;
use JsonException;

final class PluginRequestSignature
{
    public const VERSION = 'yvsou-plugin-request-v1';

    /**
     * Build an unambiguous, deterministic message for Ed25519 signing.
     *
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public static function message(
        string $method,
        string $pathAndQuery,
        string $body,
        string $instanceId,
        string $keyId,
        int $timestamp,
        string $nonce,
        string $audience,
    ): string {
        $method = strtoupper($method);
        if (!preg_match('/\\A[A-Z]{3,10}\\z/D', $method)) {
            throw new InvalidArgumentException('Invalid HTTP method.');
        }
        if ($pathAndQuery === '' || $pathAndQuery[0] !== '/' || str_contains($pathAndQuery, "\\n") || str_contains($pathAndQuery, "\\r")) {
            throw new InvalidArgumentException('Invalid request target.');
        }
        if (!preg_match('/\\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\\z/D', $instanceId)) {
            throw new InvalidArgumentException('Invalid plugin instance ID.');
        }
        if (!preg_match('/\\A[A-Za-z0-9._:-]{1,128}\\z/D', $keyId)) {
            throw new InvalidArgumentException('Invalid plugin key ID.');
        }
        if ($timestamp <= 0) {
            throw new InvalidArgumentException('Invalid request timestamp.');
        }
        if (!preg_match('/\\A[A-Za-z0-9_-]{16,128}\\z/D', $nonce)) {
            throw new InvalidArgumentException('Invalid request nonce.');
        }
        if ($audience === '' || strlen($audience) > 255 || str_contains($audience, "\\n") || str_contains($audience, "\\r")) {
            throw new InvalidArgumentException('Invalid request audience.');
        }

        return json_encode([
            self::VERSION,
            $method,
            $pathAndQuery,
            hash('sha256', $body),
            $instanceId,
            $keyId,
            (string) $timestamp,
            $nonce,
            $audience,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Verify a base64url Ed25519 signature against a raw 32-byte public key.
     */
    public static function verify(string $message, string $signature, string $publicKey): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || !preg_match('/\\A[A-Za-z0-9_-]{86}\\z/D', $signature)) {
            return false;
        }

        $encoded = strtr($signature, '-_', '+/');
        $decoded = base64_decode($encoded . '==', true);
        if (!is_string($decoded) || strlen($decoded) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($decoded, $message, $publicKey);
        } catch (\\SodiumException) {
            return false;
        }
    }
}
