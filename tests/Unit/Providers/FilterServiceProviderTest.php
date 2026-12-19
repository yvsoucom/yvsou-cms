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

    }
    public function test_plugin_and_theme_filter_php_are_not_executed_in_core(): void
    {
        foreach (['plugin', 'theme'] as $type) {
            $pluginName = '__test_' . $type . '_filter_' . bin2hex(random_bytes(4));
            $pluginRoot = base_path('plugins/' . $pluginName);
            $marker = storage_path('framework/testing/' . $pluginName . '.executed');

            File::ensureDirectoryExists($pluginRoot . '/Filters');
            File::ensureDirectoryExists(dirname($marker));
            File::put($pluginRoot . '/enabled.flag', 'enabled');
            File::put($pluginRoot . '/plugin.json', json_encode([
                'name' => $pluginName,
                'type' => $type,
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
}

