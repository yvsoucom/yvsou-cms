<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\PluginCredentialEnvelopeEncryptor;
use App\Services\Plugins\Supervisor\SupervisorCredentialKeyStore;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PluginCredentialEnvelopeEncryptorTest extends TestCase
{
    private string $directory;
    private string $path;
    private mixed $previousPath;
    private mixed $previousOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-hpke-keys-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->path = $this->directory . '/trusted-keys.json';
        $this->previousPath = config('plugin_supervisor.credential_keys_file');
        $this->previousOwner = config('plugin_supervisor.trusted_owner_uid');

        $pair = sodium_crypto_box_keypair();
        $public = sodium_crypto_box_publickey($pair);
        $encoded = rtrim(strtr(base64_encode($public), '+/', '-_'), '=');
        file_put_contents($this->path, json_encode(['credential-2026' => $encoded], JSON_THROW_ON_ERROR));
        chmod($this->path, 0600);

        config([
            'plugin_supervisor.credential_keys_file' => $this->path,
            'plugin_supervisor.trusted_owner_uid' => fileowner($this->directory),
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @rmdir($this->directory);
        config([
            'plugin_supervisor.credential_keys_file' => $this->previousPath,
            'plugin_supervisor.trusted_owner_uid' => $this->previousOwner,
        ]);
        parent::tearDown();
    }

    public function test_it_encrypts_database_credentials_into_a_recipient_bound_envelope(): void
    {
        $encryptor = new PluginCredentialEnvelopeEncryptor(new SupervisorCredentialKeyStore());
        $context = $this->context();
        $credentials = [
            'driver' => 'mysql',
            'host' => 'database.internal',
            'port' => 3306,
            'database' => 'edu_plugin',
            'username' => 'edu_runtime',
            'password' => 'secret-value-that-must-not-escape',
        ];

        $first = $encryptor->encrypt($credentials, $context, 'credential-2026');
        $second = $encryptor->encrypt($credentials, $context, 'credential-2026');

        self::assertSame('credential-2026', $first['key_id']);
        self::assertSame(32, strlen($this->decode($first['enc'])));
        self::assertGreaterThan(16, strlen($this->decode($first['ciphertext'])));
        self::assertNotSame($first['enc'], $second['enc']);
        self::assertNotSame($first['ciphertext'], $second['ciphertext']);
        self::assertStringNotContainsString($credentials['password'], json_encode($first, JSON_THROW_ON_ERROR));
    }

    public function test_it_rejects_unpinned_keys_and_invalid_context_or_credential_fields(): void
    {
        $encryptor = new PluginCredentialEnvelopeEncryptor(new SupervisorCredentialKeyStore());
        $credentials = [
            'driver' => 'mysql',
            'host' => 'database.internal',
            'database' => 'edu_plugin',
            'username' => 'edu_runtime',
            'password' => 'secret',
        ];

        try {
            $encryptor->encrypt($credentials, $this->context(), 'unknown-key');
            self::fail('Expected unknown key to be rejected.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }

        $invalidContext = $this->context();
        $invalidContext['generation'] = -1;
        $this->expectException(InvalidArgumentException::class);
        $encryptor->encrypt($credentials, $invalidContext, 'credential-2026');
    }

    public function test_it_rejects_arbitrary_runtime_options_in_the_credential_payload(): void
    {
        $encryptor = new PluginCredentialEnvelopeEncryptor(new SupervisorCredentialKeyStore());
        $credentials = [
            'driver' => 'mysql',
            'host' => 'database.internal',
            'database' => 'edu_plugin',
            'username' => 'edu_runtime',
            'password' => 'secret',
            'options' => ['arbitrary_path' => '/etc/passwd'],
        ];

        $this->expectException(InvalidArgumentException::class);
        $encryptor->encrypt($credentials, $this->context(), 'credential-2026');
    }

    private function context(): array
    {
        return [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174020',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174021',
            'plugin_id' => 'EduPlugin',
            'generation' => 8,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 3,
        ];
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
