<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\PluginCredentialEnvelopeService;
use App\Services\Plugins\Supervisor\SupervisorCredentialEnvelope;
use App\Services\Plugins\Supervisor\SupervisorCredentialKeyStore;
use Tests\TestCase;
use RuntimeException;

final class PluginCredentialEnvelopeServiceTest extends TestCase
{
    private string $directory;
    private string $path;
    private mixed $previousPath;
    private mixed $previousOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-envelope-service-' . bin2hex(random_bytes(8));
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

    public function test_it_uses_only_a_pinned_recipient_key(): void
    {
        $service = new PluginCredentialEnvelopeService(
            new SupervisorCredentialKeyStore(),
            new SupervisorCredentialEnvelope(),
        );
        $context = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174030',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174031',
            'plugin_id' => 'EduPlugin',
            'generation' => 2,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 1,
        ];

        $envelope = $service->seal([
            'driver' => 'sqlite',
            'database' => '/var/lib/yvsou-plugin-runtime/databases/EduPlugin/database.sqlite',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
        ], 'credential-2026', $context);

        self::assertSame('credential-2026', $envelope['key_id']);
        self::assertSame(32, strlen($this->decode($envelope['enc'])));
        self::assertGreaterThan(16, strlen($this->decode($envelope['ciphertext'])));
    }

    public function test_it_does_not_accept_a_caller_supplied_unpinned_key(): void
    {
        $service = new PluginCredentialEnvelopeService(
            new SupervisorCredentialKeyStore(),
            new SupervisorCredentialEnvelope(),
        );

        $this->expectException(RuntimeException::class);
        $service->seal([
            'driver' => 'sqlite',
            'database' => '/var/lib/yvsou-plugin-runtime/databases/EduPlugin/database.sqlite',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
        ], 'caller-selected-key', [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174030',
            'idempotency_key' => '123e4567-e89b-42d3-a456-426614174031',
            'plugin_id' => 'EduPlugin',
            'generation' => 2,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 1,
        ]);
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
