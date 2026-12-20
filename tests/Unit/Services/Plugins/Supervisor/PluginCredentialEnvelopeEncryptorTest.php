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
    private string $recipientSecret;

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
        $this->recipientSecret = sodium_crypto_box_secretkey($pair);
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
        self::assertSame($credentials, json_decode($this->decrypt($first, $context), true, 16, JSON_THROW_ON_ERROR));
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

    private function decrypt(array $envelope, string $recipientSecret, array $context): string
    {
        $enc = $this->decode($envelope['enc']);
        $recipientPublic = sodium_crypto_scalarmult_base($recipientSecret);
        $dh = sodium_crypto_scalarmult($recipientSecret, $enc);
        $kemSuite = "KEM\x00\x20";
        $eaePrk = hash_hmac('sha256', 'HPKE-v1' . $kemSuite . 'eae_prk' . $dh, str_repeat("\x00", 32), true);
        $shared = $this->expand($kemSuite, $eaePrk, 'shared_secret', $enc . $recipientPublic, 32);
        $suite = "HPKE\x00\x20\x00\x01\x00\x02";
        $pskIDHash = hash_hmac('sha256', 'HPKE-v1' . $suite . 'psk_id_hash', str_repeat("\x00", 32), true);
        $infoHash = hash_hmac('sha256', 'HPKE-v1' . $suite . 'info_hash' . 'YVSOU-CMS plugin credential delivery v1', str_repeat("\x00", 32), true);
        $scheduleContext = "\x00" . $pskIDHash . $infoHash;
        $secret = hash_hmac('sha256', 'HPKE-v1' . $suite . 'secret', $shared, true);
        $key = $this->expand($suite, $secret, 'key', $scheduleContext, 32);
        $nonce = $this->expand($suite, $secret, 'base_nonce', $scheduleContext, 12);
        $aadFields = $context + ['key_id' => $envelope['key_id']];
        ksort($aadFields, SORT_STRING);
        $aad = json_encode($aadFields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $ciphertext = $this->decode($envelope['ciphertext']);
        $tag = substr($ciphertext, -16);
        $encrypted = substr($ciphertext, 0, -16);

        return (string) openssl_decrypt($encrypted, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
    }

    private function expand(string $suite, string $prk, string $label, string $info, int $length): string
    {
        $labeledInfo = pack('n', $length) . 'HPKE-v1' . $suite . $label . $info;
        $output = '';
        $previous = '';
        for ($counter = 1; strlen($output) < $length; $counter++) {
            $previous = hash_hmac('sha256', $previous . $labeledInfo . chr($counter), $prk, true);
            $output .= $previous;
        }

        return substr($output, 0, $length);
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
