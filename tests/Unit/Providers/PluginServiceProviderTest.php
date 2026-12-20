<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Providers;

use App\\Providers\\PluginServiceProvider;
use Illuminate\\Support\\Facades\\File;
use Tests\\TestCase;

final class PluginServiceProviderTest extends TestCase
{
    public function test_enabled_plugin_php_provider_is_not_loaded_into_core(): void
    {
        $pluginRoot = base_path('plugins/__test_enabled_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/src/FixtureServiceProvider.php', <<<'PHP'
<?php
namespace Tests\\Fixtures\\Plugins;
use Illuminate\\Support\\ServiceProvider;
class FixtureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('plugin.fixture.must_not_load', 'loaded');
    }
}
PHP);

        try {
            (new PluginServiceProvider($this->app))->register();

            self::assertFalse($this->app->bound('plugin.fixture.must_not_load'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }

    public function test_disabled_plugin_php_provider_is_not_loaded_into_core(): void
    {
        $pluginRoot = base_path('plugins/__test_disabled_fixture');
        File::ensureDirectoryExists($pluginRoot . '/src');
        File::put($pluginRoot . '/src/DisabledServiceProvider.php', <<<'PHP'
<?php
namespace Tests\\Fixtures\\Plugins;
use Illuminate\\Support\\ServiceProvider;
class DisabledServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('plugin.fixture.disabled', 'must-not-load');
    }
}
PHP);

        try {
            (new PluginServiceProvider($this->app))->register();

            self::assertFalse($this->app->bound('plugin.fixture.disabled'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }
}
