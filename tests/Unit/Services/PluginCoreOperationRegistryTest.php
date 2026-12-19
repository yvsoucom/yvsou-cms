<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\Plugins\PluginCoreOperationRegistry;
use LogicException;
use Tests\TestCase;

final class PluginCoreOperationRegistryTest extends TestCase
{
    public function test_operation_is_denied_without_an_explicit_plugin_grant(): void
    {
        config(['plugin_access.grants.DemoPlugin.read' => []]);
        $registry = new PluginCoreOperationRegistry();
        $registry->registerRead('identity.current_user', static fn () => ['id' => 7]);

        $this->expectException(LogicException::class);
        $registry->execute('DemoPlugin', 'read', 'identity.current_user', []);
    }

    public function test_granted_read_operation_executes_registered_core_handler(): void
    {
        config(['plugin_access.grants.DemoPlugin.read' => ['identity.current_user']]);
        $registry = new PluginCoreOperationRegistry();
        $registry->registerRead('identity.current_user', static fn (array $input) => ['id' => 7]);

        self::assertSame(
            ['id' => 7],
            $registry->execute('DemoPlugin', 'read', 'identity.current_user', [])
        );
    }

    public function test_write_is_denied_when_only_read_is_granted(): void
    {
        config(['plugin_access.grants.DemoPlugin.read' => ['identity.current_user']]);
        $registry = new PluginCoreOperationRegistry();
        $registry->registerWrite('account.credit', static fn () => true);

        $this->expectException(LogicException::class);
        $registry->execute('DemoPlugin', 'write', 'account.credit', []);
    }

    public function test_unregistered_operation_cannot_be_invoked_even_if_granted(): void
    {
        config(['plugin_access.grants.DemoPlugin.read' => ['identity.email']]);
        $registry = new PluginCoreOperationRegistry();

        $this->expectException(LogicException::class);
        $registry->execute('DemoPlugin', 'read', 'identity.email', []);
    }
}
