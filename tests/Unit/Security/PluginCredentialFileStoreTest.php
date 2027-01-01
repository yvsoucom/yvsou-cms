<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\PluginCredentialFileStore;
use RuntimeException;
use Tests\TestCase;

final class PluginCredentialFileStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-plugin-credentials-' . bin2hex(random_bytes(8));
        config(['plugins.credential_path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/credential-ledger.json');
        @unlink($this->directory . '/outside.json');
        @unlink($this->directory . '/.credential-ledger.lock');
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_credentials_are_file_backed_and_permissions_are_restricted(): void
    {
        $store = new PluginCredentialFileStore();
        $hash = hash('sha256', 'opaque-bearer');
        $record = [
            'registration_id' => 'registration-1',
            'key_id' => 'key-1',
            'scopes' => ['posts.read'],
            'credential_generation' => 2,
            'expires_at' => time() + 120,
        ];

        $store->put($hash, $record);

        self::assertSame($record, $store->get($hash));
        self::assertSame(0700, fileperms($this->directory) & 0777);
        self::assertSame(0600, fileperms($this->directory . '/credential-ledger.json') & 0777);
        self::assertSame(0600, fileperms($this->directory . '/.credential-ledger.lock') & 0777);
    }

    public function test_expired_credentials_are_not_returned(): void
    {
        $store = new PluginCredentialFileStore();
        $hash = hash('sha256', 'expired-bearer');
        $store->put($hash, [
            'registration_id' => 'registration-1',
            'key_id' => 'key-1',
            'scopes' => ['posts.read'],
            'credential_generation' => 0,
            'expires_at' => time() + 1,
        ]);

        sleep(2);

        self::assertNull($store->get($hash));
    }

    public function test_user_delegations_are_atomically_consumed_once_and_bound_to_audience(): void
    {
        $store = new PluginCredentialFileStore();
        $hash = hash('sha256', 'one-time-user-delegation');
        $store->putDelegation($hash, [
            'registration_id' => '123e4567-e89b-12d3-a456-426614174000',
            'key_id' => str_repeat('a', 32),
            'audience' => 'eduplugin',
            'subject_id' => 42,
            'scopes' => ['shortcodes.render'],
            'credential_generation' => 3,
            'expires_at' => time() + 120,
        ]);

        self::assertNull($store->consumeDelegation($hash, 'moneyplugin'));
        self::assertSame(42, $store->consumeDelegation($hash, 'eduplugin')['subject_id']);
        self::assertNull($store->consumeDelegation($hash, 'eduplugin'));
    }

    public function test_corrupt_credential_ledger_fails_closed(): void
    {
        mkdir($this->directory, 0700, true);
        file_put_contents($this->directory . '/credential-ledger.json', '{broken');

        $this->expectException(RuntimeException::class);
        (new PluginCredentialFileStore())->get(hash('sha256', 'opaque-bearer'));
    }

    public function test_symbolic_link_ledger_is_rejected(): void
    {
        mkdir($this->directory, 0700, true);
        file_put_contents($this->directory . '/outside.json', '{"version":1,"credentials":[]}');
        symlink($this->directory . '/outside.json', $this->directory . '/credential-ledger.json');

        $this->expectException(RuntimeException::class);
        (new PluginCredentialFileStore())->get(hash('sha256', 'opaque-bearer'));
    }

    public function test_invalid_hash_and_record_are_rejected(): void
    {
        $store = new PluginCredentialFileStore();
        try {
            $store->put('not-a-hash', []);
            self::fail('Invalid credential record was accepted.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }
}
