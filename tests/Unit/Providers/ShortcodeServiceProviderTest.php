<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Providers;

use App\\Providers\\ShortcodeServiceProvider;
use App\\Services\\PluginShortcodeManager;
use App\\Services\\ShortcodeManager;
use Illuminate\\Support\\Facades\\File;
use Tests\\TestCase;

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

    public function test_boot_does_not_include_enabled_plugin_shortcode_php_files(): void
    {
        $pluginRoot = base_path('plugins/__test_shortcode_fixture');
        File::ensureDirectoryExists($pluginRoot . '/Shortcodes');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/Shortcodes/register.php', <<<'PHP'
<?php
app()->instance('plugin.shortcode.fixture.loaded', true);
PHP);

        try {
            $provider = new ShortcodeServiceProvider($this->app);
            $provider->register();
            $provider->boot();

            self::assertFalse($this->app->bound('plugin.shortcode.fixture.loaded'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }
}
