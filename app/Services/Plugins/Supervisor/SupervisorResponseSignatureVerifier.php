<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use JsonException;

final class SupervisorResponseSignatureVerifier
{
    public function __construct(private readonly SupervisorSigningKeyStore $keys) {}

    /**
     * Verify a detached Ed25519 signature over an RFC-8785-compatible payload.
     * The accepted protocol payload uses strings, booleans, null, arrays, and
     * integers only; floating-point values are rejected to avoid number ambiguity.
     */
    public function verify(string $canonicalPayload, string $keyId, string $signature): bool
    {
        if (!extension_loaded('sodium')
            || strlen($canonicalPayload) < 2
            || strlen($canonicalPayload) > 65536
            || preg_match('/\A[A-Za-z0-9_-]{86}\z/D', $signature) !== 1) {
            return false;
        }

        try {
            $decoded = json_decode($canonicalPayload, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (!$decoded instanceof \stdClass || !$this->hasSafeJsonValues($decoded)) {
            return false;
        }

        try {
            $normalized = $this->canonicalize($decoded);
        } catch (\InvalidArgumentException) {
            return false;
        }

        if (!hash_equals($normalized, $canonicalPayload)) {
            return false;
        }

        $publicKey = $this->keys->find($keyId);
        if ($publicKey === null) {
            return false;
        }

        $rawSignature = base64_decode(strtr($signature, '-_', '+/'), true);
        if ($rawSignature === false || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES
            || rtrim(strtr(base64_encode($rawSignature), '+/', '-_'), '=') !== $signature) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($rawSignature, $canonicalPayload, $publicKey);
    }

    private function hasSafeJsonValues(mixed $value): bool
    {
        if ($value === null || is_string($value) || is_bool($value) || is_int($value)) {
            return true;
        }

        if (is_float($value)) {
            return false;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if (!$this->hasSafeJsonValues($item)) {
                    return false;
                }
            }

            return true;
        }

        if ($value instanceof \stdClass) {
            foreach (get_object_vars($value) as $item) {
                if (!$this->hasSafeJsonValues($item)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private function canonicalize(mixed $value): string
    {
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if (is_array($value)) {
            return '[' . implode(',', array_map(fn ($item): string => $this->canonicalize($item), $value)) . ']';
        }

        if ($value instanceof \stdClass) {
            $members = get_object_vars($value);
            $keys = array_keys($members);
            usort($keys, static fn (string $left, string $right): int => strcmp($left, $right));
            $parts = [];

            foreach ($keys as $key) {
                $parts[] = json_encode($key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . $this->canonicalize($members[$key]);
            }

            return '{' . implode(',', $parts) . '}';
        }

        throw new \InvalidArgumentException('Unsupported canonical JSON value.');
    }
}
