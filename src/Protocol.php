<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Pure protocol primitives shared by framework adapters and native PHP apps.
 *
 * HTTP transport and durable storage are intentionally injected/left to adapters;
 * this class has no Laravel, database, or process-lifecycle dependency.
 */
final class Protocol
{
    public const REGISTRATION_VERSION = 'yvsou-plugin-registration-v1';
    public const POLL_VERSION = 'yvsou-plugin-registration-poll-v1';
    public const METADATA_VERSION = 'yvsou-plugin-runtime-metadata-v1';
    public const REQUEST_VERSION = 'yvsou-plugin-request-v1';
    public const RECEIPT_VERSION = 'yvsou-plugin-approval-v1';

    /** @param array<string,mixed> $value */
    public static function canonicalJson(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $encoded): string
    {
        if ($encoded === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/D', $encoded)) {
            throw new InvalidArgumentException('Invalid Base64url value.');
        }
        $decoded = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true);
        if (!is_string($decoded)) {
            throw new InvalidArgumentException('Invalid Base64url value.');
        }
        return $decoded;
    }

    public static function keyId(string $rawPublicKey): string
    {
        if (strlen($rawPublicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Ed25519 public key must be 32 bytes.');
        }
        return substr(hash('sha256', $rawPublicKey), 0, 32);
    }

    /** @param array<string,mixed> $details */
    public static function registrationTranscript(array $details, string $publicKey, string $nonce, int $timestamp): string
    {
        self::assertNonceAndTimestamp($nonce, $timestamp);
        if (strlen(self::decode($publicKey)) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Invalid Ed25519 public key.');
        }
        $required = ['display_name', 'description', 'version', 'operator', 'deployment_type', 'requested_scopes'];
        if (array_keys($details) !== $required || !in_array($details['deployment_type'], ['local', 'remote'], true)
            || !is_array($details['requested_scopes'])) {
            throw new InvalidArgumentException('Registration details do not match protocol v1.');
        }
        return self::canonicalJson([
            'protocol' => self::REGISTRATION_VERSION,
            'details' => $details,
            'public_key' => $publicKey,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
        ]);
    }

    public static function pollTranscript(string $registrationId, string $keyId, string $nonce, int $timestamp): string
    {
        self::assertIdentity($registrationId, $keyId);
        self::assertNonceAndTimestamp($nonce, $timestamp);
        return self::canonicalJson([
            'protocol' => self::POLL_VERSION,
            'registration_id' => $registrationId,
            'key_id' => $keyId,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
        ]);
    }

    /** @param array<string,mixed> $metadata */
    public static function metadataTranscript(string $registrationId, string $keyId, array $metadata, string $nonce, int $timestamp): string
    {
        self::assertIdentity($registrationId, $keyId);
        self::assertNonceAndTimestamp($nonce, $timestamp);
        return self::canonicalJson([
            'protocol' => self::METADATA_VERSION,
            'registration_id' => $registrationId,
            'key_id' => $keyId,
            'metadata' => $metadata,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
        ]);
    }

    public static function requestTranscript(
        string $method,
        string $pathAndQuery,
        string $body,
        string $registrationId,
        string $keyId,
        int $timestamp,
        string $nonce,
        string $audience,
    ): string {
        $method = strtoupper($method);
        if (!preg_match('/\A[A-Z]{3,10}\z/D', $method)) {
            throw new InvalidArgumentException('Invalid HTTP method.');
        }
        if ($pathAndQuery === '' || $pathAndQuery[0] !== '/' || str_contains($pathAndQuery, '#')
            || str_contains($pathAndQuery, "\r") || str_contains($pathAndQuery, "\n")) {
            throw new InvalidArgumentException('Invalid HTTP request target.');
        }
        self::assertIdentity($registrationId, $keyId);
        self::assertNonceAndTimestamp($nonce, $timestamp);
        if ($audience === '' || strlen($audience) > 255 || str_contains($audience, "\r") || str_contains($audience, "\n")) {
            throw new InvalidArgumentException('Invalid Core audience.');
        }
        return self::canonicalJson([
            self::REQUEST_VERSION,
            $method,
            $pathAndQuery,
            hash('sha256', $body),
            $registrationId,
            $keyId,
            (string) $timestamp,
            $nonce,
            $audience,
        ]);
    }

    public static function sign(string $transcript, string $secretKey): string
    {
        if (strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Invalid Ed25519 secret key.');
        }
        return self::encode(sodium_crypto_sign_detached($transcript, $secretKey));
    }

    public static function verify(string $transcript, string $signature, string $publicKey): bool
    {
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }
        try {
            $rawSignature = self::decode($signature);
            return strlen($rawSignature) === SODIUM_CRYPTO_SIGN_BYTES
                && sodium_crypto_sign_verify_detached($rawSignature, $transcript, $publicKey);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string,mixed> $receipt */
    public static function verifyReceipt(array $receipt, string $signature, string $pinnedCorePublicKey): bool
    {
        if (strlen($pinnedCorePublicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ($receipt['protocol'] ?? null) !== self::RECEIPT_VERSION
            || ($receipt['core_key_id'] ?? null) !== self::keyId($pinnedCorePublicKey)) {
            return false;
        }
        return self::verify(self::canonicalJson($receipt), $signature, $pinnedCorePublicKey);
    }

    public static function assertNonceAndTimestamp(string $nonce, int $timestamp): void
    {
        if ($timestamp <= 0 || !preg_match('/\A[A-Za-z0-9_-]{16,128}\z/D', $nonce)) {
            throw new InvalidArgumentException('Invalid protocol timestamp or nonce.');
        }
    }

    private static function assertIdentity(string $registrationId, string $keyId): void
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $registrationId)
            || !preg_match('/\A[a-f0-9]{32}\z/D', $keyId)) {
            throw new InvalidArgumentException('Invalid registration or key identity.');
        }
    }
}
