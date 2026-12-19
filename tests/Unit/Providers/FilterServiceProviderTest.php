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
use Illuminate\Support\Facades\File;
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
    public function test_enabled_application_plugin_filter_php_is_not_executed_in_core(): void
    {
        $pluginName = '__test_api_filter_' . bin2hex(random_bytes(4));
        $pluginRoot = base_path('plugins/' . $pluginName);
        $marker = storage_path('framework/testing/' . $pluginName . '.executed');

        File::ensureDirectoryExists($pluginRoot . '/Filters');
        File::ensureDirectoryExists(dirname($marker));
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/plugin.json', json_encode([
            'name' => $pluginName,
            'type' => 'plugin',
        ]));
        File::put(
            $pluginRoot . '/Filters/execute.php',
            '<?php file_put_contents(' . var_export($marker, true) . ', "executed");'
        );

        try {
            (new FilterServiceProvider($this->app))->boot();

            self::assertFileDoesNotExist($marker);
        } finally {
            File::deleteDirectory($pluginRoot);
            File::delete($marker);
        }
    }

}

