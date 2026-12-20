<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\SupervisorCredentialKeyStore;
use Tests\TestCase;

final class SupervisorCredentialKeyStoreTest extends TestCase
{
    private string $directory;
    private string $path;
    private string $previousPath;
    private mixed $previousOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-credential-keys-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->path = $this->directory . '/trusted-keys.json';
        $this->previousPath = (string) config('plugin_supervisor.credential_keys_file');
        $this->previousOwner = config('plugin_supervisor.trusted_owner_uid');
        config([
            'plugin_supervisor.credential_keys_file' => $this->path,
            'plugin_supervisor.trusted_owner_uid' => fileowner($this->directory),
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @unlink($this->directory . '/trusted-keys-link.json');
        @rmdir($this->directory);
        config([
            'plugin_supervisor.credential_keys_file' => $this->previousPath,
            'plugin_supervisor.trusted_owner_uid' => $this->previousOwner,
        ]);
        parent::tearDown();
    }

    public function test_it_loads_only_a_pinned_x25519_public_key_from_a_protected_file(): void
    {
        $pair = sodium_crypto_box_keypair();
        $public = sodium_crypto_box_publickey($pair);
        $encoded = rtrim(strtr(base64_encode($public), '+/', '-_'), '=');
        file_put_contents($this->path, json_encode(['credential-2026' => $encoded], JSON_THROW_ON_ERROR));
        chmod($this->path, 0600);

        $store = new SupervisorCredentialKeyStore();

        self::assertSame($public, $store->find('credential-2026'));
        self::assertNull($store->find('unknown-key'));
        self::assertNull($store->find('../credential-2026'));
    }

    public function test_it_rejects_writable_key_files_and_symlink_paths(): void
    {
        $pair = sodium_crypto_box_keypair();
        $public = sodium_crypto_box_publickey($pair);
        $encoded = rtrim(strtr(base64_encode($public), '+/', '-_'), '=');
        file_put_contents($this->path, json_encode(['credential-2026' => $encoded], JSON_THROW_ON_ERROR));
        chmod($this->path, 0664);

        $store = new SupervisorCredentialKeyStore();
        self::assertNull($store->find('credential-2026'));

        chmod($this->path, 0600);
        $link = $this->directory . '/trusted-keys-link.json';
        symlink($this->path, $link);
        config(['plugin_supervisor.credential_keys_file' => $link]);

        self::assertNull($store->find('credential-2026'));
    }

    public function test_it_rejects_low_order_x25519_public_keys(): void
    {
        foreach ([str_repeat("\\0", SODIUM_CRYPTO_BOX_PUBLICKEYBYTES), "\\x01" . str_repeat("\\0", SODIUM_CRYPTO_BOX_PUBLICKEYBYTES - 1)] as $public) {
            $encoded = rtrim(strtr(base64_encode($public), '+/', '-_'), '=');
            file_put_contents($this->path, json_encode(['credential-2026' => $encoded], JSON_THROW_ON_ERROR));
            chmod($this->path, 0600);

            self::assertNull((new SupervisorCredentialKeyStore())->find('credential-2026'));
        }
    }

    public function test_it_rejects_invalid_public_key_encodings(): void
    {
        file_put_contents($this->path, json_encode(['credential-2026' => str_repeat('A', 43)], JSON_THROW_ON_ERROR));
        chmod($this->path, 0600);

        self::assertNull((new SupervisorCredentialKeyStore())->find('credential-2026'));
    }
}
