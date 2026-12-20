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
    private const MAX_SAFE_JSON_INTEGER = 9007199254740991;

    private const RESPONSE_STATUSES = [
        'ok',
        'rejected',
        'not_found',
        'conflict',
        'stale_generation',
        'challenge_invalid',
        'challenge_expired',
        'unavailable',
        'internal_error',
    ];

    public function __construct(private readonly SupervisorSigningKeyStore $keys) {}

    /**
     * Verify a detached Ed25519 signature over the restricted JCS profile
     * currently supported by Core: printable ASCII strings and keys, safe-range
     * integers, booleans, null, arrays, and objects. Floats are rejected.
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


    /**
     * Verify a complete canonical wire response, including its detached signature.
     * Requiring canonical wire bytes also rejects duplicate keys and alternate
     * encodings before any response field is used.
     *
     * @return array<string, mixed>|null
     */
    public function verifyResponseFrame(string $wirePayload, array $expected): ?array
    {
        if (strlen($wirePayload) < 2 || strlen($wirePayload) > 65536) {
            return null;
        }

        try {
            $decoded = json_decode($wirePayload, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!$decoded instanceof \\stdClass || !$this->hasSafeJsonValues($decoded)
            || !property_exists($decoded, 'signature') || !is_string($decoded->signature)
            || !property_exists($decoded, 'key_id') || !is_string($decoded->key_id)) {
            return null;
        }

        try {
            $canonicalWire = $this->canonicalize($decoded);
            if (!hash_equals($canonicalWire, $wirePayload)) {
                return null;
            }
            $signature = $decoded->signature;
            $keyId = $decoded->key_id;
            unset($decoded->signature);
            $canonicalUnsigned = $this->canonicalize($decoded);
        } catch (\\InvalidArgumentException|JsonException) {
            return null;
        }

        if (!$this->verifyResponse($canonicalUnsigned, $keyId, $signature, $expected)) {
            return null;
        }

        try {
            $response = json_decode($wirePayload, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($response) ? $response : null;
    }

    /**
     * Verify signature and bind the signed response to the exact outstanding request.
     *
     * Expected fields: protocol, request_id, plugin_id, generation,
     * package_digest; credential_version is additionally required when supplied.
     */
    public function verifyResponse(
        string $canonicalPayload,
        string $keyId,
        string $signature,
        array $expected,
    ): bool {
        $expectedRequired = ['protocol', 'request_id', 'plugin_id', 'generation', 'package_digest'];
        $expectedAllowed = [...$expectedRequired, 'credential_version'];

        if (array_diff($expectedRequired, array_keys($expected)) !== []
            || array_diff(array_keys($expected), $expectedAllowed) !== []
            || !is_int($expected['protocol'] ?? null)
            || $expected['protocol'] < 1
            || !is_string($expected['request_id'] ?? null)
            || preg_match('/\\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\\z/iD', $expected['request_id']) !== 1
            || !is_string($expected['plugin_id'] ?? null)
            || preg_match('/\\A[A-Za-z][A-Za-z0-9_-]{0,63}\\z/D', $expected['plugin_id']) !== 1
            || !is_int($expected['generation'] ?? null)
            || $expected['generation'] < 0
            || $expected['generation'] > self::MAX_SAFE_JSON_INTEGER
            || !is_string($expected['package_digest'] ?? null)
            || preg_match('/\\A[a-f0-9]{64}\\z/D', $expected['package_digest']) !== 1
            || (array_key_exists('credential_version', $expected)
                && (!is_int($expected['credential_version']) || $expected['credential_version'] < 1))) {
            return false;
        }

        if (!$this->verify($canonicalPayload, $keyId, $signature)) {
            return false;
        }

        try {
            $response = json_decode($canonicalPayload, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        $required = [
            'protocol', 'request_id', 'status', 'plugin_id', 'generation',
            'package_digest', 'supervisor_instance_id', 'observed_at', 'key_id',
        ];
        $allowed = [...$required, 'credential_version'];
        $keys = array_keys($response);

        if (array_diff($required, $keys) !== []
            || array_diff($keys, $allowed) !== []
            || ($response['key_id'] ?? null) !== $keyId
            || !is_string($response['status'])
            || !in_array($response['status'], self::RESPONSE_STATUSES, true)
            || !is_string($response['supervisor_instance_id'])
            || preg_match('/\\A[A-Za-z0-9_-]{1,128}\\z/D', $response['supervisor_instance_id']) !== 1
            || !$this->isUtcTimestamp($response['observed_at'] ?? null)) {
            return false;
        }

        foreach (['protocol', 'request_id', 'plugin_id', 'generation', 'package_digest'] as $field) {
            if (!array_key_exists($field, $expected) || ($response[$field] ?? null) !== $expected[$field]) {
                return false;
            }
        }

        $expectsCredentialVersion = array_key_exists('credential_version', $expected);
        $responseHasCredentialVersion = array_key_exists('credential_version', $response);

        if ($expectsCredentialVersion !== $responseHasCredentialVersion) {
            return false;
        }

        if ($expectsCredentialVersion
            && (!is_int($expected['credential_version'])
                || $expected['credential_version'] < 1
                || $response['credential_version'] !== $expected['credential_version'])) {
            return false;
        }

        return true;
    }


    private function isUtcTimestamp(mixed $value): bool
    {
        if (!is_string($value)
            || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $value) !== 1) {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value);

        return $date !== false && $date->format('Y-m-d\TH:i:s\Z') === $value;
    }

    private function hasSafeJsonValues(mixed $value): bool
    {
        if ($value === null || is_bool($value)) {
            return true;
        }

        if (is_string($value)) {
            // The protocol currently uses ASCII-only strings. This keeps PHP's
            // serializer within the explicitly supported canonical JSON subset.
            return preg_match('/\\A[\\x20-\\x7E]*\\z/D', $value) === 1;
        }

        if (is_int($value)) {
            return $value >= -self::MAX_SAFE_JSON_INTEGER
                && $value <= self::MAX_SAFE_JSON_INTEGER;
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
                if (preg_match('/\\A[\\x20-\\x7E]*\\z/D', $key) !== 1) {
                    throw new \InvalidArgumentException('Protocol object keys must be ASCII.');
                }

                $parts[] = json_encode($key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . $this->canonicalize($members[$key]);
            }

            return '{' . implode(',', $parts) . '}';
        }

        throw new \InvalidArgumentException('Unsupported canonical JSON value.');
    }
}
