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
    public function test_enabled_application_plugin_shortcode_php_is_not_executed_in_core(): void
    {
        $pluginName = '__test_api_shortcode_' . bin2hex(random_bytes(4));
        $pluginRoot = base_path('plugins/' . $pluginName);
        $marker = storage_path('framework/testing/' . $pluginName . '.executed');

        \\Illuminate\\Support\\Facades\\File::ensureDirectoryExists($pluginRoot . '/Shortcodes');
        \\Illuminate\\Support\\Facades\\File::ensureDirectoryExists(dirname($marker));
        \\Illuminate\\Support\\Facades\\File::put($pluginRoot . '/enabled.flag', 'enabled');
        \\Illuminate\\Support\\Facades\\File::put($pluginRoot . '/plugin.json', json_encode([
            'name' => $pluginName,
            'type' => 'plugin',
        ]));
        \\Illuminate\\Support\\Facades\\File::put(
            $pluginRoot . '/Shortcodes/execute.php',
            '<?php file_put_contents(' . var_export($marker, true) . ', "executed");'
        );

        try {
            (new ShortcodeServiceProvider($this->app))->boot();

            self::assertFileDoesNotExist($marker);
        } finally {
            \\Illuminate\\Support\\Facades\\File::deleteDirectory($pluginRoot);
            \\Illuminate\\Support\\Facades\\File::delete($marker);
        }
    }

}

