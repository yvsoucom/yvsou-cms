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
    public function test_enabled_theme_provider_is_discovered_and_registered(): void
    {
        $pluginRoot = base_path('plugins/__test_enabled_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/plugin.json', json_encode(['name' => '__test_enabled_fixture', 'type' => 'theme']));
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

            self::assertSame('loaded', $this->app->make('plugin.fixture.enabled'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }


    public function test_enabled_application_plugin_provider_is_not_loaded_into_core(): void
    {
        $pluginRoot = base_path('plugins/__test_api_plugin_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/plugin.json', json_encode(['name' => '__test_api_plugin_fixture', 'type' => 'plugin']));
        File::put($pluginRoot . '/src/ApiPluginServiceProvider.php', <<<'PHP'
<?php
namespace Tests\Fixtures\Plugins;
use Illuminate\Support\ServiceProvider;
class ApiPluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('plugin.fixture.api.loaded', true);
    }
}
PHP);

        try {
            (new PluginServiceProvider($this->app))->register();

            self::assertFalse($this->app->bound('plugin.fixture.api.loaded'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }

    public function test_plugin_without_enabled_flag_is_not_loaded(): void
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
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }
}
