<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\PluginRequestNonceStore;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class PluginRequestNonceStoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['plugins.auth_cache_store' => 'array']);
        Cache::store('array')->flush();
    }

    public function test_nonce_can_only_be_claimed_once_for_an_instance_and_key(): void
    {
        $store = new PluginRequestNonceStore();

        self::assertTrue($store->claim('instance-1', 'key-1', '0123456789abcdef'));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef'));
        self::assertTrue($store->claim('instance-2', 'key-1', '0123456789abcdef'));
        self::assertTrue($store->claim('instance-1', 'key-2', '0123456789abcdef'));
    }

    public function test_invalid_nonce_claims_are_rejected(): void
    {
        $store = new PluginRequestNonceStore();

        self::assertFalse($store->claim('instance-1', 'key-1', 'short'));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef', 0));
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef', 901));
    }

    public function test_database_and_array_cache_are_rejected_for_plugin_replay_protection(): void
    {
        $store = new PluginRequestNonceStore();

        config(['plugins.auth_cache_store' => 'database']);
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef'));

        config(['plugins.auth_cache_store' => 'array']);
        self::assertFalse($store->claim('instance-1', 'key-1', '0123456789abcdef'));
    }

    public function test_missing_plugin_cache_configuration_fails_closed(): void
    {
        config(['plugins.auth_cache_store' => null]);

        self::assertFalse((new PluginRequestNonceStore())->claim('instance-1', 'key-1', '0123456789abcdef'));
    }
}
