<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\\Providers;

use App\\Services\\FilterManager;
use App\\Services\\PluginFilterManager;
use Illuminate\\Support\\ServiceProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class FilterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FilterManager::class, fn () => new FilterManager());
        $this->app->alias(FilterManager::class, 'filter');
        $this->app->singleton(PluginFilterManager::class, fn () => new PluginFilterManager());
    }

    public function boot(): void
    {
        // Plugin filters execute in their isolated service, never in Core.
        $this->loadCoreFiltersFrom(app_path('Filters'));
    }

    private function loadCoreFiltersFrom(string $directory): void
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
