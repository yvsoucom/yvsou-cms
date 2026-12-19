<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\Plugins\PluginStorage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PluginStorageTest extends TestCase
{
    public function test_table_names_are_scoped_to_plugin_prefix(): void
    {
        $storage = new PluginStorage('MoneyPlugin');

        self::assertSame('moneyplugin_transactions', $storage->tableName('transactions'));
    }

    public function test_plugin_cannot_supply_an_already_prefixed_or_invalid_table_name(): void
    {
        $storage = new PluginStorage('MoneyPlugin');

        $this->expectException(InvalidArgumentException::class);
        $storage->tableName('moneyplugin_transactions');
    }

    public function test_plugin_identity_must_be_a_safe_slug(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PluginStorage('../Core');
    }
}
