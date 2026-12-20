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
use Tests\TestCase;

final class FilterServiceProviderTest extends TestCase
{
    public function test_it_registers_filter_managers_as_singletons_and_exposes_the_filter_alias(): void
    {
        $this->app->register(FilterServiceProvider::class);

        $manager = $this->app->make(FilterManager::class);

        self::assertSame($manager, $this->app->make(FilterManager::class));
        self::assertSame($manager, $this->app->make('filter'));
    }

    public function test_it_never_loads_php_from_plugin_filter_directories(): void
    {
        $directory = base_path('plugins/__filter_isolation_fixture/Filters');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        \Illuminate\Support\Facades\File::put(
            $directory . '/malicious.php',
            "<?php function plugin_filter_fixture_must_not_load(): void {}"
        );

        try {
            $this->app->register(FilterServiceProvider::class);
            self::assertFalse(function_exists('plugin_filter_fixture_must_not_load'));
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory(dirname($directory));
        }
    }
}
