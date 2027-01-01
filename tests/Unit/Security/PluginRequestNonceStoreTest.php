<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\PluginRequestNonceStore;
use Tests\TestCase;

final class PluginRequestNonceStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-nonce-ledger-' . bin2hex(random_bytes(8));
        config(['plugins.nonce_path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/nonce-ledger.json');
        @unlink($this->directory . '/outside.json');
        @unlink($this->directory . '/.nonce-ledger.lock');
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_nonce_can_only_be_claimed_once_for_an_instance_and_key(): void
    {
        $store = new PluginRequestNonceStore();

        self::assertTrue($store->claim('instance-1', 'key-1', '0123456789abcdef'));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef'));
        self::assertTrue($store->claim('instance-2', 'key-1', '0123456789abcdef'));
        self::assertTrue($store->claim('instance-1', 'key-2', '0123456789abcdef'));
        self::assertSame(0700, fileperms($this->directory) & 0777);
        self::assertSame(0600, fileperms($this->directory . '/nonce-ledger.json') & 0777);
        self::assertSame(0600, fileperms($this->directory . '/.nonce-ledger.lock') & 0777);
    }

    public function test_invalid_nonce_claims_are_rejected(): void
    {
        $store = new PluginRequestNonceStore();

        self::assertFalse($store->claim('instance-1', 'key-1', 'short'));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef', 0));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef', 901));
    }

    public function test_corrupt_ledger_fails_closed_without_resetting_replay_history(): void
    {
        mkdir($this->directory, 0700, true);
        file_put_contents($this->directory . '/nonce-ledger.json', '{broken');

        self::assertFalse((new PluginRequestNonceStore())->claim('instance-1', 'key-1', '0123456789abcdef'));
    }

    public function test_symbolic_link_ledger_fails_closed(): void
    {
        mkdir($this->directory, 0700, true);
        $target = $this->directory . '/outside.json';
        file_put_contents($target, '{}');
        symlink($target, $this->directory . '/nonce-ledger.json');

        self::assertFalse((new PluginRequestNonceStore())->claim('instance-1', 'key-1', '0123456789abcdef'));
    }

    public function test_missing_nonce_path_fails_closed(): void
    {
        config(['plugins.nonce_path' => null]);

        self::assertFalse((new PluginRequestNonceStore())->claim('instance-1', 'key-1', '0123456789abcdef'));
    }
}
