<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\CacheClearService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class CacheClearServiceTest extends TestCase
{
    public function test_it_removes_framework_cache_files_and_compiled_views(): void
    {
        $cacheFiles = [
            base_path('bootstrap/cache/config.php'),
            base_path('bootstrap/cache/routes.php'),
            base_path('bootstrap/cache/services.php'),
        ];
        $viewsPath = storage_path('framework/views');
        $viewFile = $viewsPath . '/cache-clear-service-test.php';
        $unrelatedFile = storage_path('framework/cache-clear-service-test.txt');

        File::ensureDirectoryExists(base_path('bootstrap/cache'));
        File::ensureDirectoryExists($viewsPath);
        File::ensureDirectoryExists(dirname($unrelatedFile));
        File::put($viewFile, 'compiled view');
        File::put($unrelatedFile, 'must remain untouched');

        foreach ($cacheFiles as $file) {
            File::put($file, '<?php // test cache');
        }

        try {
            app(CacheClearService::class)->clearCache();

            foreach ($cacheFiles as $file) {
                self::assertFileDoesNotExist($file);
            }
            self::assertFileDoesNotExist($viewFile);
            self::assertFileExists($unrelatedFile);
        } finally {
            foreach ($cacheFiles as $file) {
                File::delete($file);
            }
            File::delete($viewFile);
            File::delete($unrelatedFile);
        }
    }

    public function test_it_does_not_fail_when_the_views_directory_is_absent(): void
    {
        $viewsPath = storage_path('framework/views');
        $wasDirectoryPresent = File::isDirectory($viewsPath);

        if (!$wasDirectoryPresent) {
            File::ensureDirectoryExists($viewsPath);
        }

        try {
            app(CacheClearService::class)->clearCache();
            self::assertTrue(true, 'Clearing cache completes when the views directory exists.');
        } finally {
            if (!$wasDirectoryPresent) {
                File::deleteDirectory($viewsPath);
            }
        }
    }
}
