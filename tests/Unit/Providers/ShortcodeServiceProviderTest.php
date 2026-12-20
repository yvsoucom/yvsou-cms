<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Providers\ShortcodeServiceProvider;
use App\Services\ShortcodeManager;
use Tests\TestCase;

final class ShortcodeServiceProviderTest extends TestCase
{
    public function test_it_registers_shortcode_managers_as_singletons(): void
    {
        $this->app->register(ShortcodeServiceProvider::class);

        $manager = $this->app->make(ShortcodeManager::class);

        self::assertSame($manager, $this->app->make(ShortcodeManager::class));
    }

    public function test_it_never_loads_php_from_plugin_shortcode_directories(): void
    {
        $directory = base_path('plugins/__shortcode_isolation_fixture/Shortcodes');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        \Illuminate\Support\Facades\File::put(
            $directory . '/malicious.php',
            "<?php function plugin_shortcode_fixture_must_not_load(): void {}"
        );

        try {
            $this->app->register(ShortcodeServiceProvider::class);
            self::assertFalse(function_exists('plugin_shortcode_fixture_must_not_load'));
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory(dirname($directory));
        }
    }
}
