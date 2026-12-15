<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Providers\FilterServiceProvider;
use App\Services\FilterManager;
use App\Services\PluginFilterManager;
use Tests\TestCase;

final class FilterServiceProviderTest extends TestCase
{
    public function test_it_registers_filter_managers_as_singletons_and_exposes_the_filter_alias(): void
    {
        $this->app->register(FilterServiceProvider::class);

        $manager = $this->app->make(FilterManager::class);

        self::assertSame($manager, $this->app->make(FilterManager::class));
        self::assertSame($manager, $this->app->make('filter'));

        $pluginManager = $this->app->make(PluginFilterManager::class);
        self::assertSame($pluginManager, $this->app->make(PluginFilterManager::class));
    }
}
