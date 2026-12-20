<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\SystemdPluginRuntimeDriver;
use RuntimeException;
use Tests\TestCase;

final class SystemdPluginRuntimeDriverTest extends TestCase
{
    public function test_plugin_id_must_be_valid_and_allowlisted_before_systemd_is_called(): void
    {
        config([
            'plugin_runtime.enabled' => true,
            'plugin_runtime.allowed_plugins' => ['eduplugin'],
        ]);

        $driver = new SystemdPluginRuntimeDriver();

        try {
            $driver->start('eduplugin; touch /tmp/pwned');
            self::fail('Invalid plugin IDs must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame('Invalid plugin identifier.', $exception->getMessage());
        }

        try {
            $driver->start('moneyplugin');
            self::fail('Non-allowlisted plugin IDs must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame('Plugin is not allowlisted for runtime control.', $exception->getMessage());
        }
    }

    public function test_unit_prefix_cannot_be_overridden(): void
    {
        config([
            'plugin_runtime.enabled' => true,
            'plugin_runtime.allowed_plugins' => ['eduplugin'],
            'plugin_runtime.systemd.unit_prefix' => 'attacker@',
        ]);

        try {
            (new SystemdPluginRuntimeDriver())->start('eduplugin');
            self::fail('The systemd unit prefix must remain fixed.');
        } catch (RuntimeException $exception) {
            self::assertSame('Unsupported systemd unit prefix.', $exception->getMessage());
        }
    }
}
