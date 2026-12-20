<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Providers;

use App\Services\ShortcodeManager;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Core-owned shortcodes only. Plugin shortcodes are served by
 * isolated plugin runtimes and cannot register callbacks in the Core process.
 */
final class ShortcodeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShortcodeManager::class);
    }

    public function boot(): void
    {
        $directory = app_path('Shortcodes');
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
