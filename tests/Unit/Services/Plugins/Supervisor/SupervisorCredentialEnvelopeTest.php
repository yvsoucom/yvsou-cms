<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\SupervisorCredentialEnvelope;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SupervisorCredentialEnvelopeTest extends TestCase
{
    public function test_it_seals_database_credentials_to_a_pinned_x25519_key(): void
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            self::markTestSkipped('Sodium and OpenSSL are required.');
        }

        $pair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($pair);
        $secret = [
            'driver' => 'mysql',
            'host' => 'db.internal',
            'port' => 3306,
            'database' => 'edu_plugin',
            'username' => 'edu_runtime',
            'password' => 'do-not-expose-this-secret',
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => [],
        ];
        $context = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174010',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174011',
            'plugin_id' => 'EduPlugin',
            'generation' => 8,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 3,
        ];

        $envelope = (new SupervisorCredentialEnvelope())->seal(
            $secret,
            'credential-2026',
            $publicKey,
            $context,
        );

        self::assertSame(['key_id', 'enc', 'ciphertext'], array_keys($envelope));
        self::assertSame('credential-2026', $envelope['key_id']);
        self::assertSame(32, strlen(self::decodeBase64Url($envelope['enc'])));
        self::assertGreaterThan(16, strlen(self::decodeBase64Url($envelope['ciphertext'])));
        self::assertStringNotContainsString($secret['password'], $envelope['ciphertext']);
    }

    public function test_it_rejects_unpinned_key_ids_and_invalid_contexts(): void
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            self::markTestSkipped('Sodium and OpenSSL are required.');
        }

        $pair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($pair);
        $service = new SupervisorCredentialEnvelope();
        $context = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174010',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174011',
            'plugin_id' => 'EduPlugin',
            'generation' => 8,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 3,
        ];

        try {
            $service->seal(['driver' => 'sqlite'], '../untrusted', $publicKey, $context);
            self::fail('Expected invalid key ID to be rejected.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }

        $context['generation'] = -1;
        try {
            $service->seal(['driver' => 'sqlite'], 'credential-2026', $publicKey, $context);
            self::fail('Expected invalid generation to be rejected.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }


    public function test_it_rejects_low_order_recipient_keys_without_exposing_crypto_errors(): void
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            self::markTestSkipped('Sodium and OpenSSL are required.');
        }

        $context = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174010',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174011',
            'plugin_id' => 'EduPlugin',
            'generation' => 8,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 3,
        ];

        try {
            (new SupervisorCredentialEnvelope())->seal(
                [
                    'driver' => 'sqlite',
                    'database' => '/var/lib/yvsou-plugin-runtime/databases/EduPlugin/database.sqlite',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                    'busy_timeout' => 5000,
                    'journal_mode' => 'WAL',
                    'synchronous' => 'NORMAL',
                ],
                'credential-2026',
                str_repeat("\\0", SODIUM_CRYPTO_BOX_PUBLICKEYBYTES),
                $context,
            );
            self::fail('Expected low-order recipient key to be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame('Credential envelope creation failed.', $exception->getMessage());
        }
    }


    public function test_it_rejects_sqlite_credentials_pointing_at_another_plugin_directory(): void
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            self::markTestSkipped('Sodium and OpenSSL are required.');
        }

        $pair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($pair);
        $context = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174010',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174011',
            'plugin_id' => 'EduPlugin',
            'generation' => 8,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 3,
        ];

        $this->expectException(RuntimeException::class);
        (new SupervisorCredentialEnvelope())->seal([
            'driver' => 'sqlite',
            'database' => '/var/lib/yvsou-plugin-runtime/databases/MoneyPlugin/database.sqlite',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
        ], 'credential-2026', $publicKey, $context);
    }

    private static function decodeBase64Url(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        self::assertNotFalse($decoded);
        self::assertSame(rtrim(strtr(base64_encode($decoded), '+/', '-_'), '='), $value);

        return $decoded;
    }
}
