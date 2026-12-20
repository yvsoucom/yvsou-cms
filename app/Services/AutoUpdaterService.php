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
use ZipArchive;
use Throwable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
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
        if (
            !is_string($latestTag)
            || preg_match('/\\Av[0-9A-Za-z][0-9A-Za-z._-]{0,63}\\z/D', $latestTag) !== 1
            || !version_compare($this->app_version, $latestTag, '<')
        ) {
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

        $checksumAsset = collect($release['assets'] ?? [])
            ->firstWhere('name', 'checksums-sha256.txt');
        $checksumUrl = $checksumAsset['browser_download_url'] ?? null;
        if (!is_string($checksumUrl) || parse_url($checksumUrl, PHP_URL_SCHEME) !== 'https' || parse_url($checksumUrl, PHP_URL_HOST) !== 'github.com') {
            Log::warning('Update release does not provide a trusted SHA-256 checksum file.');
            return null;
        }

        $fileName = 'update-' . $latestTag . '-' . bin2hex(random_bytes(6)) . '.zip';
        $tempPath = storage_path("app/{$fileName}");
        File::ensureDirectoryExists(dirname($tempPath));

        $checksumResponse = Http::timeout(30)->get($checksumUrl);
        if ($checksumResponse->failed()) {
            Log::warning('Could not download update checksum manifest.');
            return null;
        }

        $response = Http::timeout(120)->sink($tempPath)->get($zipUrl);
        if ($response->failed() || !is_file($tempPath)) {
            @unlink($tempPath);
            Log::error("Failed to download ZIP from GitHub: {$zipUrl}");
            return null;
        }

        $expectedHash = null;
        foreach (preg_split('/\r?\n/', $checksumResponse->body()) as $checksumLine) {
            if (preg_match('/\A([a-fA-F0-9]{64})\s+\*?' . preg_quote('installvendor-' . $latestTag . '.zip', '/') . '\z/', trim($checksumLine), $matches) === 1) {
                $expectedHash = strtolower($matches[1]);
                break;
            }
        }

        $actualHash = hash_file('sha256', $tempPath);
        if (!is_string($expectedHash) || !is_string($actualHash) || !hash_equals($expectedHash, strtolower($actualHash))) {
            @unlink($tempPath);
            Log::error('Update archive SHA-256 verification failed.');
            return null;
        }

        return $tempPath;
    }


    public function runPostUpdate(): bool
    {
        try {
            $commands = [
                ['migrate', ['--force' => true]],
                ['config:clear', []],
                ['cache:clear', []],
                ['route:clear', []],
                ['view:clear', []],
            ];

            foreach ($commands as [$command, $arguments]) {
                $exitCode = Artisan::call($command, $arguments);
                $output = Artisan::output();

                if ($exitCode !== 0) {
                    Log::error('Post-update command failed.', [
                        'command' => $command,
                        'exit_code' => $exitCode,
                        'output' => '[REDACTED]',
                    ]);

                    return false;
                }
            }

            Log::info('Post-update migrations and cache clearing completed.');

            return true;
        } catch (Throwable $exception) {
            Log::error('Post-update processing failed.', [
                'exception_class' => get_class($exception),
                'message' => '[REDACTED]',
            ]);

            return false;
        }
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

            if (is_link($srcPath)) {
                continue;
            }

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

    /**
     * Create a restorable database backup before changing application files.
     * SQLite is copied with VACUUM INTO; MySQL/PostgreSQL require their native
     * dump utilities. The updater fails closed if a consistent backup cannot
     * be produced.
     */
    private function backupDatabase(string $backupDirectory): array
    {
        $connectionName = config('database.default');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();
        $config = $connection->getConfig();
        $databaseBackup = $backupDirectory . DIRECTORY_SEPARATOR . 'database-backup';
        File::ensureDirectoryExists($databaseBackup);
        @chmod($databaseBackup, 0700);

        if ($driver === 'sqlite') {
            $databasePath = $config['database'] ?? null;
            if (!is_string($databasePath) || $databasePath === '' || $databasePath === ':memory:') {
                throw new RuntimeException('Automatic updates require a file-backed SQLite database.');
            }

            $sourcePath = str_starts_with($databasePath, DIRECTORY_SEPARATOR)
                ? $databasePath
                : base_path($databasePath);
            if (!is_file($sourcePath) || !is_readable($sourcePath)) {
                throw new RuntimeException('The configured SQLite database file is missing or unreadable.');
            }

            $targetPath = $databaseBackup . DIRECTORY_SEPARATOR . 'database.sqlite';
            $pdo = $connection->getPdo();
            $pdo->exec('PRAGMA wal_checkpoint(FULL)');
            if (is_file($targetPath)) {
                File::delete($targetPath);
            }
            $pdo->exec('VACUUM INTO ' . $pdo->quote($targetPath));
            if (!is_file($targetPath) || filesize($targetPath) === 0) {
                throw new RuntimeException('SQLite database backup could not be verified.');
            }
            @chmod($targetPath, 0600);

            return ['driver' => 'sqlite', 'path' => $targetPath, 'database_path' => $sourcePath];
        }

        if ($driver === 'mysql') {
            $dumpBinary = $this->findExecutable('mysqldump');
            $restoreBinary = $this->findExecutable('mysql');
            if (!$dumpBinary || !$restoreBinary) {
                throw new RuntimeException('MySQL updates require mysqldump and mysql client utilities for verified backup and restore.');
            }

            $targetPath = $databaseBackup . DIRECTORY_SEPARATOR . 'database.sql';
            $arguments = [
                $dumpBinary,
                '--single-transaction',
                '--routines',
                '--triggers',
                '--host=' . ($config['host'] ?? '127.0.0.1'),
                '--port=' . ($config['port'] ?? 3306),
                '--user=' . ($config['username'] ?? ''),
                '--result-file=' . $targetPath,
                (string) ($config['database'] ?? ''),
            ];
            $process = new Process($arguments, base_path(), [
                'MYSQL_PWD' => (string) ($config['password'] ?? ''),
            ], null, 600);
            $process->run();
            if (!$process->isSuccessful() || !is_file($targetPath) || filesize($targetPath) === 0) {
                throw new RuntimeException('MySQL database backup failed; inspect the redacted application log.');
            }
            @chmod($targetPath, 0600);

            return ['driver' => 'mysql', 'path' => $targetPath, 'restore_binary' => $restoreBinary, 'config' => $config];
        }

        if ($driver === 'pgsql') {
            $dumpBinary = $this->findExecutable('pg_dump');
            $restoreBinary = $this->findExecutable('pg_restore');
            if (!$dumpBinary || !$restoreBinary) {
                throw new RuntimeException('PostgreSQL updates require pg_dump and pg_restore utilities for verified backup and restore.');
            }

            $targetPath = $databaseBackup . DIRECTORY_SEPARATOR . 'database.dump';
            $arguments = [
                $dumpBinary,
                '--format=custom',
                '--no-owner',
                '--file=' . $targetPath,
                '--host=' . ($config['host'] ?? '127.0.0.1'),
                '--port=' . ($config['port'] ?? 5432),
                '--username=' . ($config['username'] ?? ''),
                (string) ($config['database'] ?? ''),
            ];
            $process = new Process($arguments, base_path(), [
                'PGPASSWORD' => (string) ($config['password'] ?? ''),
            ], null, 600);
            $process->run();
            if (!$process->isSuccessful() || !is_file($targetPath) || filesize($targetPath) === 0) {
                throw new RuntimeException('PostgreSQL database backup failed; inspect the redacted application log.');
            }
            @chmod($targetPath, 0600);

            return ['driver' => 'pgsql', 'path' => $targetPath, 'restore_binary' => $restoreBinary, 'config' => $config];
        }

        throw new RuntimeException('Automatic updates do not support database driver: ' . $driver);
    }

    private function findExecutable(string $binary): ?string
    {
        $process = new Process(['sh', '-lc', 'command -v ' . escapeshellarg($binary)]);
        $process->run();
        if (!$process->isSuccessful()) {
            return null;
        }

        $path = trim($process->getOutput());
        return $path !== '' && is_executable($path) ? $path : null;
    }

    private function restoreDatabase(array $backup): void
    {
        if (($backup['driver'] ?? null) === 'sqlite') {
            $source = $backup['path'] ?? null;
            $destination = $backup['database_path'] ?? null;
            if (!is_string($source) || !is_file($source) || !is_string($destination)) {
                throw new RuntimeException('SQLite backup metadata is invalid.');
            }

            DB::purge();
            if (!copy($source, $destination)) {
                throw new RuntimeException('Could not restore the SQLite database backup.');
            }
            DB::purge();
            return;
        }

        $config = $backup['config'] ?? [];
        $driver = $backup['driver'] ?? '';
        if ($driver === 'mysql') {
            $process = new Process([
                $backup['restore_binary'],
                '--host=' . ($config['host'] ?? '127.0.0.1'),
                '--port=' . ($config['port'] ?? 3306),
                '--user=' . ($config['username'] ?? ''),
                (string) ($config['database'] ?? ''),
            ], base_path(), ['MYSQL_PWD' => (string) ($config['password'] ?? '')], null, 600);
        } elseif ($driver === 'pgsql') {
            $process = new Process([
                $backup['restore_binary'],
                '--clean',
                '--if-exists',
                '--no-owner',
                '--exit-on-error',
                '--single-transaction',
                '--host=' . ($config['host'] ?? '127.0.0.1'),
                '--port=' . ($config['port'] ?? 5432),
                '--username=' . ($config['username'] ?? ''),
                '--dbname=' . (string) ($config['database'] ?? ''),
                $backup['path'],
            ], base_path(), ['PGPASSWORD' => (string) ($config['password'] ?? '')], null, 600);
            $process->run();
            if (!$process->isSuccessful()) {
                throw new RuntimeException('PostgreSQL database restore failed; inspect the redacted application log.');
            }
            return;
        } else {
            throw new RuntimeException('Unsupported database backup driver.');
        }

        $input = fopen($backup['path'], 'rb');
        if ($input === false) {
            throw new RuntimeException('Could not open database backup for restore.');
        }

        try {
            $process->setInput($input);
            $process->run();
        } finally {
            fclose($input);
        }

        if (!$process->isSuccessful()) {
            throw new RuntimeException('MySQL database restore failed; inspect the redacted application log.');
        }
    }

    private function copyTree(string $source, string $destination, array $exclude = [], bool $private = false): void
    {
        if (!is_dir($source)) {
            throw new RuntimeException('Backup source directory is missing: ' . $source);
        }

        File::ensureDirectoryExists($destination);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relative = str_replace($source . DIRECTORY_SEPARATOR, '', $item->getPathname());
            foreach ($exclude as $skip) {
                if ($relative === $skip || str_starts_with($relative, $skip . DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }

            $target = $destination . DIRECTORY_SEPARATOR . $relative;
            if ($item->isLink()) {
                continue;
            }
            if ($item->isDir()) {
                File::ensureDirectoryExists($target);
                if ($private) {
                    @chmod($target, 0700);
                }
            } else {
                File::ensureDirectoryExists(dirname($target));
                if (!copy($item->getPathname(), $target)) {
                    throw new RuntimeException('Could not back up application file: ' . $relative);
                }
                @chmod($target, $private ? 0600 : (fileperms($item->getPathname()) & 0777));
            }
        }
    }

    private function restoreApplicationFiles(string $backupDirectory): void
    {
        $this->copyTree($backupDirectory, base_path(), ['database-backup', 'backup-manifest.json']);
    }

    public function updateFromZip($zipPath, $destination): bool
    {
        $exclude = ['.env', 'storage', 'bootstrap/cache', 'themes'];
        $tempRoot = storage_path('app/tmp_update');
        $backupDir = storage_path('app/update-backups/' . date('Ymd_His') . '-' . bin2hex(random_bytes(4)));
        $maintenanceEnabled = false;
        $databaseBackup = null;
        $filesChanged = false;
        $rollbackSucceeded = false;
        $lockHandle = null;

        try {
            File::ensureDirectoryExists(storage_path('app'));
            $lockHandle = fopen(storage_path('app/update.lock'), 'c');
            if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
                if (is_resource($lockHandle)) {
                    fclose($lockHandle);
                }
                $lockHandle = null;
                throw new RuntimeException('Another update is already running, or the update lock cannot be acquired.');
            }

            if (!is_file($zipPath) || !is_readable($zipPath)) {
                throw new RuntimeException('Update archive is missing or unreadable.');
            }
            if (realpath($destination) !== realpath(base_path())) {
                throw new RuntimeException('Updates may only be applied to the current application root.');
            }

            if (File::exists($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
            File::makeDirectory($tempRoot, 0755, true);
            $this->extractZipSafely((string) $zipPath, $tempRoot);
            $directories = File::directories($tempRoot);
            if (count($directories) === 1 && File::files($tempRoot) === []) {
                $sourceRoot = $directories[0];
            } else {
                $sourceRoot = $tempRoot;
            }

            foreach (['artisan', 'composer.json', 'bootstrap/app.php', 'config/version.php', 'database/migrations'] as $required) {
                if (!File::exists($sourceRoot . DIRECTORY_SEPARATOR . $required)) {
                    throw new RuntimeException('Update archive is incomplete; missing ' . $required);
                }
            }

            $backupParent = dirname($backupDir);
            File::ensureDirectoryExists($backupParent);
            File::makeDirectory($backupDir, 0700, true);
            @chmod($backupParent, 0700);
            @chmod($backupDir, 0700);

            // Database backup must succeed before application files are touched.
            $databaseBackup = $this->backupDatabase($backupDir);
            $this->copyTree(base_path(), $backupDir, ['storage', 'node_modules'], true);
            File::ensureDirectoryExists($backupDir . DIRECTORY_SEPARATOR . 'database');
            File::put($backupDir . DIRECTORY_SEPARATOR . 'backup-manifest.json', json_encode([
                'created_at' => now()->toIso8601String(),
                'current_version' => $this->app_version,
                'target_version' => basename($zipPath),
                'database_driver' => $databaseBackup['driver'],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            @chmod($backupDir . DIRECTORY_SEPARATOR . 'backup-manifest.json', 0600);

            $downCode = Artisan::call('down', ['--retry' => 60]);
            if ($downCode !== 0) {
                throw new RuntimeException('Could not enable maintenance mode; update aborted.');
            }
            $maintenanceEnabled = true;

            $filesChanged = true;
            $this->copyFiles($sourceRoot, $destination, $exclude);

            if (!$this->runPostUpdate()) {
                throw new RuntimeException('Post-update migrations or cache clearing failed.');
            }

            $upCode = Artisan::call('up');
            if ($upCode !== 0) {
                throw new RuntimeException('The update completed but the application could not leave maintenance mode.');
            }
            $maintenanceEnabled = false;

            Log::info('[Updater] Update completed; verified backup retained at ' . $backupDir);
            return true;
        } catch (Throwable $exception) {
            Log::error('[Updater] Update failed; attempting rollback.', [
                'backup' => $backupDir,
                'files_changed' => $filesChanged,
                'database_backup_created' => $databaseBackup !== null,
                'exception_class' => get_class($exception),
                'message' => '[REDACTED]',
            ]);

            if ($databaseBackup !== null) {
                try {
                    if ($filesChanged && File::isDirectory($backupDir)) {
                        $this->restoreApplicationFiles($backupDir);
                    }
                    $this->restoreDatabase($databaseBackup);
                    Artisan::call('config:clear');
                    Artisan::call('cache:clear');
                    Artisan::call('route:clear');
                    Artisan::call('view:clear');
                    $rollbackSucceeded = true;
                    Log::warning('[Updater] Rollback completed from backup: ' . $backupDir);
                } catch (Throwable $rollbackException) {
                    Log::critical('[Updater] Automatic rollback failed; manual recovery is required.', [
                        'backup' => $backupDir,
                        'exception_class' => get_class($rollbackException),
                        'message' => '[REDACTED]',
                    ]);
                }
            }

            return false;
        } finally {
            if (File::exists($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }
            // Keep the site in maintenance mode if rollback failed; exposing a
            // partially restored application could cause further data damage.
            if ($maintenanceEnabled && $rollbackSucceeded) {
                try {
                    Artisan::call('up');
                } catch (Throwable $exception) {
                    Log::critical('[Updater] Could not disable maintenance mode after update/rollback.', [
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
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
            $seenEntries = [];
            $totalUncompressedBytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (!is_string($entryName) || $entryName === '' || str_contains($entryName, "\0")) {
                    throw new RuntimeException('Update archive contains an invalid entry name.');
                }

                $normalizedEntry = rtrim($entryName, '/');
                if ($normalizedEntry === '' || isset($seenEntries[$normalizedEntry])) {
                    throw new RuntimeException('Update archive contains duplicate or conflicting entry paths.');
                }
                $seenEntries[$normalizedEntry] = true;

                $segments = explode('/', $normalizedEntry);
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

    private function hardenLegacyWebSocketConfig(string $configPath): void
    {
        $contents = File::get($configPath);
        $replacements = [
            "env('WEBSOCKET_ENABLED', true)" => "env('WEBSOCKET_ENABLED', false)",
            "env('WEBSOCKET_HOST', '0.0.0.0')" => "env('WEBSOCKET_HOST', '127.0.0.1')",
            "env('WEBSOCKET_WORKER_COUNT', 4)" => "env('WEBSOCKET_WORKER_COUNT', 1)",
            "env('SWOOLE_HOST', '0.0.0.0')" => "env('SWOOLE_HOST', '127.0.0.1')",
            "env('SWOOLE_WORKER_NUM', 4)" => "env('SWOOLE_WORKER_NUM', 1)",
        ];

        $updated = str_replace(array_keys($replacements), array_values($replacements), $contents);

        if (!str_contains($updated, "'max_message_bytes'")) {
            $portLine = "    'port' => env('WEBSOCKET_PORT', 8080),";
            if (str_contains($updated, $portLine)) {
                $updated = str_replace(
                    $portLine,
                    $portLine . PHP_EOL . PHP_EOL
                        . "    // Maximum incoming WebSocket message size in bytes." . PHP_EOL
                        . "    'max_message_bytes' => env('WEBSOCKET_MAX_MESSAGE_BYTES', 65536),",
                    $updated
                );
            }
        }

        if ($updated !== $contents && File::put($configPath, $updated) === false) {
            throw new RuntimeException('Could not safely update legacy WebSocket configuration defaults.');
        }
    }

    private function mergeApiTokenGuard(string $configPath): void
    {
        $contents = File::get($configPath);
        if (str_contains($contents, "'api' =>") || str_contains($contents, '"api" =>')) {
            return;
        }

        $marker = "'guards' => [";
        $position = strpos($contents, $marker);
        if ($position === false) {
            Log::warning('Could not merge the API token guard into the existing auth configuration.');
            return;
        }

        $insertAt = $position + strlen($marker);
        $guard = PHP_EOL
            . "        'api' => [" . PHP_EOL
            . "            'driver' => 'api-token'," . PHP_EOL
            . "            'provider' => 'users'," . PHP_EOL
            . "        ]," . PHP_EOL;

        $updated = substr($contents, 0, $insertAt) . $guard . substr($contents, $insertAt);
        if (File::put($configPath, $updated) === false) {
            throw new RuntimeException('Could not merge the API token guard into auth configuration.');
        }
    }

    private function copyFiles(string $source, string $destination, array $exclude): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', str_replace($source . DIRECTORY_SEPARATOR, '', $file->getPathname()));

            foreach ($exclude as $skip) {
                if ($relativePath === $skip || str_starts_with($relativePath, $skip . '/')) {
                    continue 2;
                }
            }

            // DefaultTheme ships with the CMS core; separately installed extensions remain untouched.
            if (
                ($relativePath === 'plugins' || str_starts_with($relativePath, 'plugins/'))
                && $relativePath !== 'plugins'
                && $relativePath !== 'plugins/DefaultTheme'
                && !str_starts_with($relativePath, 'plugins/DefaultTheme/')
            ) {
                continue;
            }

            $target = $destination . DIRECTORY_SEPARATOR . $relativePath;

            // Preserve site-specific configuration, but install new config files and
            // safely migrate only the core defaults that changed for this release.
            if ($relativePath === 'config') {
                if (!is_dir($target)) {
                    File::makeDirectory($target, 0755, true);
                }
                continue;
            }

            if (str_starts_with($relativePath, 'config/')) {
                if ($relativePath === 'config/version.php') {
                    // The application version is owned by the core release, unlike
                    // site-specific configuration, so always install the release copy.
                    File::ensureDirectoryExists(dirname($target));
                    if (!copy($file->getPathname(), $target)) {
                        throw new RuntimeException('Could not update the application version file.');
                    }
                    continue;
                } elseif ($file->isDir()) {
                    if (!is_dir($target)) {
                        File::makeDirectory($target, 0755, true);
                    }
                    continue;
                } elseif (!File::exists($target)) {
                    File::ensureDirectoryExists(dirname($target));
                    if (!copy($file->getPathname(), $target)) {
                        throw new RuntimeException("Could not install new configuration file: {$relativePath}");
                    }
                    continue;
                } else {
                    if ($relativePath === 'config/websocket.php') {
                        $this->hardenLegacyWebSocketConfig($target);
                    } elseif ($relativePath === 'config/auth.php') {
                        $this->mergeApiTokenGuard($target);
                    }
                    continue;
                }
            }

            if ($file->isDir()) {
                if (!is_dir($target)) {
                    File::makeDirectory($target, 0755, true);
                }
                continue;
            }

            File::ensureDirectoryExists(dirname($target));
            if (!copy($file->getPathname(), $target)) {
                throw new RuntimeException("Could not update application file: {$relativePath}");
            }
        }
    }


}
