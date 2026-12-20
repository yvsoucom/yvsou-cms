<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Providers;

use App\Services\FilterManager;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Core-owned filters only. Plugin callbacks execute only inside
 * their isolated runtime and are never loaded into the Core process.
 */
final class FilterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FilterManager::class);
        $this->app->alias(FilterManager::class, 'filter');
    }

    public function boot(): void
    {
        $directory = app_path('Filters');
        if (!is_dir($directory)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                require_once $file->getRealPath();
            }
        }
    }
}
