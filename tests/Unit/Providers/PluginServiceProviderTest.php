<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Providers\PluginServiceProvider;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PluginServiceProviderTest extends TestCase
{
    public function test_enabled_plugin_provider_is_not_loaded_into_core_process(): void
    {
        $pluginRoot = base_path('plugins/__test_enabled_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/src/FixtureServiceProvider.php', <<<'PHP'
<?php
namespace Tests\Fixtures\Plugins;
use Illuminate\Support\ServiceProvider;
class FixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('plugin.fixture.enabled', 'loaded');
    }
}
PHP);

        try {
            (new PluginServiceProvider($this->app))->register();

            self::assertFalse($this->app->bound('plugin.fixture.enabled'));
            self::assertFalse(class_exists(\Tests\Fixtures\Plugins\FixtureServiceProvider::class));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }

    public function test_plugin_without_enabled_flag_is_also_not_loaded(): void
    {
        $pluginRoot = base_path('plugins/__test_disabled_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/src/DisabledServiceProvider.php', <<<'PHP'
<?php
namespace Tests\Fixtures\Plugins;
use Illuminate\Support\ServiceProvider;
class DisabledServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('plugin.fixture.disabled', 'must-not-load');
    }
}
PHP);

        try {
            $this->app->register(PluginServiceProvider::class);

            self::assertFalse($this->app->bound('plugin.fixture.disabled'));
            self::assertFalse(class_exists(\Tests\Fixtures\Plugins\DisabledServiceProvider::class));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }
    public function test_core_api_routes_do_not_load_plugin_route_files(): void
    {
        $routes = file_get_contents(base_path('routes/api_v1.php'));

        self::assertIsString($routes);
        self::assertStringNotContainsString("glob(base_path('plugins/", $routes);
        self::assertStringNotContainsString('require $file', $routes);
    }

}
