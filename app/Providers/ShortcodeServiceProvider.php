<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\\Providers;

use App\\Services\\PluginShortcodeManager;
use App\\Services\\ShortcodeManager;
use Illuminate\\Support\\ServiceProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ShortcodeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShortcodeManager::class, fn () => new ShortcodeManager());
        $this->app->singleton(PluginShortcodeManager::class, fn () => new PluginShortcodeManager());
    }

    public function boot(): void
    {
        // Only Core-owned shortcode registrations may execute in this process.
        $this->loadCoreShortcodesFrom(app_path('Shortcodes'));
    }

    private function loadCoreShortcodesFrom(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                require_once $file->getRealPath();
            }
        }
    }
}
