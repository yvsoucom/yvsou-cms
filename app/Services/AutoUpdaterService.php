<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary  
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

use Illuminate\Support\Facades\File;

use Illuminate\Support\Facades\Log;
use PhpZip\ZipFile;
use RuntimeException;
use Throwable;
use Illuminate\Support\Facades\Artisan;
class AutoUpdaterService
{
    protected string $repo;
    protected string $app_version;

    public function __construct()
    {
        $this->repo = config('version.github_repo');
        $this->app_version = config('version.app_version');

    }
    public function checkLatestVersion(): ?array
    {
        $response = Http::get("https://api.github.com/repos/{$this->repo}/releases/latest");

        if ($response->failed()) {
            return null;
        }

        return $response->json();
    }

    public function isOutdated(): array
    {
        $release = $this->checkLatestVersion();
        $latest = is_array($release) ? ($release['tag_name'] ?? null) : null;
        $current = $this->app_version;

        if (!is_string($latest) || $latest === '') {
            return ['outdated' => false, 'latest' => null, 'current' => $current];
        }

        return [
            'outdated' => version_compare($current, $latest, '<'),
            'latest' => $latest,
            'current' => $current,
        ];
    }


    public function downloadLatestZip(): ?string
    {
        $release = $this->checkLatestVersion();
        if (!$release) {
            return null;
        }

        $latestTag = $release['tag_name'] ?? null;
        if (!is_string($latestTag) || $latestTag === '' || !version_compare($this->app_version, $latestTag, '<')) {
            return null;
        }

        $asset = collect($release['assets'] ?? [])
            ->firstWhere('name', 'installvendor-' . $latestTag . '.zip');

        if (!$asset) {
            \Log::warning("No matching ZIP asset found for tag {$release['tag_name']}");
            return null;
        }

        $zipUrl = $asset['browser_download_url'] ?? null;
        if (!is_string($zipUrl) || parse_url($zipUrl, PHP_URL_SCHEME) !== 'https' || parse_url($zipUrl, PHP_URL_HOST) !== 'github.com') {
            Log::warning('Rejected update asset URL because it is not a trusted HTTPS GitHub URL.');
            return null;
        }

        $fileName = 'update-' . $latestTag . '.zip';
        $tempPath = storage_path("app/{$fileName}");

        File::ensureDirectoryExists(dirname($tempPath));
        $response = Http::timeout(120)->withHeaders([
            'Accept' => 'application/vnd.github.v3+json',
        ])->sink($tempPath)->get($zipUrl);

        if ($response->failed()) {
            \Log::error("Failed to download ZIP from GitHub: {$zipUrl}");
            return null;
        }

        return $tempPath;
    }


    public function runPostUpdate(): bool
    {
        // exec('composer install --no-dev --optimize-autoloader');
        try {
            \Artisan::call('migrate', [
                '--force' => true // run without confirmation in production
            ]);
        } catch (\Exception $e) {
            Log::error("❌ Post-update migrate db fail: " . $e->getMessage());

            return false;
        }
        try {
            // Clear caches
            \Artisan::call('config:clear');
            \Artisan::call('cache:clear');
            \Artisan::call('route:clear');
            \Artisan::call('view:clear');
            \Artisan::call('config:cache');
            \Artisan::call('route:cache');
            \Artisan::call('view:cache');
            Log::info("Post-update complete.");
        } catch (\Exception $e) {
            Log::error("❌ Post-update failed: " . $e->getMessage());
            return false;
        }
        return true;
    }


    public function applyUpdate(): bool
    {
        Log::info('[Updater] Starting update process...');

        $zipPath = $this->downloadLatestZip();
        if (!$zipPath) {
            Log::error('[Updater] No update zip was downloaded.');
            return false;
        }
        Log::info("[Updater] Downloaded update zip to: {$zipPath}");

        return $this->updateFromZip($zipPath, base_path());

    }

    /** Recursive copy (overwrite) */
    private function copyRecursive($src, $dst, $exclude = [])
    {
        $items = scandir($src);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..')
                continue;

            $srcPath = $src . '/' . $item;
            $dstPath = $dst . '/' . $item;

            foreach ($exclude as $skip) {
                if ($item === $skip)
                    continue 2;
            }

            if (is_dir($srcPath)) {
                if (!is_dir($dstPath))
                    mkdir($dstPath, 0755, true);
                $this->copyRecursive($srcPath, $dstPath, $exclude);
            } else {
                copy($srcPath, $dstPath);
            }
        }
    }

    public function updateFromZip($zipPath, $destination)
    {
        $exclude = ['.env', 'storage', 'bootstrap/cache', 'config'];
        $excludebackup = ['storage'];
        $tempDir = storage_path('app/tmp_update');
        $backupDir = storage_path('app/backup_' . date('Ymd_His'));

        // 1. Backup old app
        $this->copyRecursive(base_path(), $backupDir, $excludebackup);

        // 1. Extract ZIP to temp folder
        if (File::exists($tempDir)) {
            File::deleteDirectory($tempDir);
        }
        File::makeDirectory($tempDir, 0755, true);

        $this->extractZipSafely((string) $zipPath, $tempDir);

        // Detect if ZIP has a single root folder
        $dirs = File::directories($tempDir);
        if (count($dirs) === 1) {
            $tempDir = $dirs[0];
        }

        // 2. Overwrite files first
        $this->copyFiles($tempDir, $destination, $exclude);

        // 3. Delete files not in ZIP
        $this->deleteExtraFiles($destination, $tempDir, $exclude);

        // Cleanup temp folder
        File::deleteDirectory(storage_path('app/tmp_update'));
        $this->runPostUpdate();
        return true;
    }

    /**
     * Extract a release archive only after rejecting unsafe paths and symbolic links.
     */
    private function extractZipSafely(string $zipPath, string $destination): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Cannot open update ZIP file: {$zipPath}");
        }

        try {
            if ($zip->numFiles > 20000) {
                throw new RuntimeException('Update archive contains too many entries.');
            }

            $entries = [];
            $totalUncompressedBytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (!is_string($entryName) || $entryName === '' || str_contains($entryName, "\0")) {
                    throw new RuntimeException('Update archive contains an invalid entry name.');
                }

                $segments = explode('/', rtrim($entryName, '/'));
                if (
                    str_starts_with($entryName, '/')
                    || str_contains($entryName, '\\')
                    || preg_match('/\A[A-Za-z]:/', $entryName) === 1
                    || in_array('..', $segments, true)
                    || in_array('.', $segments, true)
                ) {
                    throw new RuntimeException('Update archive contains an unsafe path.');
                }

                $stat = $zip->statIndex($i);
                $totalUncompressedBytes += (int) ($stat['size'] ?? 0);
                if ($totalUncompressedBytes > 536870912) {
                    throw new RuntimeException('Update archive exceeds the expanded-size limit.');
                }

                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === \ZipArchive::OPSYS_UNIX) {
                    $fileType = (($attributes >> 16) & 0170000);
                    if ($fileType === 0120000) {
                        throw new RuntimeException('Update archives may not contain symbolic links.');
                    }
                }

                $entries[] = $entryName;
            }

            if (!$zip->extractTo($destination, $entries)) {
                throw new RuntimeException('Could not extract the update archive.');
            }
        } finally {
            $zip->close();
        }
    }

    private function copyFiles($source, $destination, $exclude)
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $relativePath = str_replace($source . DIRECTORY_SEPARATOR, '', $file->getPathname());

            // Skip excluded paths
            foreach ($exclude as $skip) {
                if (str_starts_with($relativePath, $skip)) {
                    continue 2;
                }
            }

            $target = $destination . DIRECTORY_SEPARATOR . $relativePath;

            if ($file->isDir()) {
                if (!file_exists($target))
                    mkdir($target, 0755, true);
            } else {
                copy($file->getPathname(), $target);
            }
        }
    }

    private function deleteExtraFiles($destination, $source, $exclude)
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($destination, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        $sourceFiles = collect(File::allFiles($source))
            ->map(fn($f) => str_replace($source . DIRECTORY_SEPARATOR, '', $f->getPathname()))
            ->toArray();

        foreach ($iterator as $file) {
            $relativePath = str_replace($destination . DIRECTORY_SEPARATOR, '', $file->getPathname());

            // Skip excluded paths
            foreach ($exclude as $skip) {
                if (str_starts_with($relativePath, $skip)) {
                    continue 2;
                }
            }

            if (!in_array($relativePath, $sourceFiles)) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
        }
    }


}
