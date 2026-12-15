<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Providers\ShortcodeServiceProvider;
use App\Services\PluginShortcodeManager;
use App\Services\ShortcodeManager;
use Tests\TestCase;

final class ShortcodeServiceProviderTest extends TestCase
{
    public function test_it_registers_shortcode_managers_as_singletons(): void
    {
        $this->app->register(ShortcodeServiceProvider::class);

        $manager = $this->app->make(ShortcodeManager::class);
        $pluginManager = $this->app->make(PluginShortcodeManager::class);

        self::assertSame($manager, $this->app->make(ShortcodeManager::class));
        self::assertSame($pluginManager, $this->app->make(PluginShortcodeManager::class));
    }
}
