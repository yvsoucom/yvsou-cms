<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class PluginDatabaseManager
{
    private const REGISTRY_TABLE = 'plugin_database_connections';

    /**
     * Reserve a SQLite database path in the administrator-managed runtime root.
     * The isolated runtime creates, owns, and accesses the directory and file.
     */
    public function configureSqlite(string $plugin): void
    {
        $this->withLifecycleLock(fn () => $this->configureSqliteUnlocked($plugin));
    }

    private function configureSqliteUnlocked(string $plugin): void
    {
        $this->assertApplicationPlugin($plugin);

        // This directory is provisioned and owned by the external runtime
        // administrator. Core must never create it, chmod it, or own plugin DBs.
        $configuredRoot = config('plugin_supervisor.sqlite_root');
        if (!is_string($configuredRoot) || $configuredRoot === '' || !str_starts_with($configuredRoot, DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('An absolute administrator-managed plugin runtime SQLite root is required.');
        }

        $applicationRoot = realpath(base_path());
        $realRoot = realpath($configuredRoot);
        if (
            self::pathContainsSymbolicLink($configuredRoot)
            || $realRoot === false
            || !is_dir($realRoot)
            || $applicationRoot === false
            || $realRoot === $applicationRoot
            || str_starts_with($realRoot, rtrim($applicationRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ) {
            throw new RuntimeException('The plugin runtime SQLite root must be an existing real directory outside the Core application tree.');
        }

        $pluginDirectory = $realRoot . DIRECTORY_SEPARATOR . $plugin;
        if (is_link($pluginDirectory)) {
            throw new RuntimeException('The runtime-owned plugin database directory must not be a symbolic link.');
        }
        if (file_exists($pluginDirectory)) {
            $realPluginDirectory = realpath($pluginDirectory);
            if ($realPluginDirectory === false || dirname($realPluginDirectory) !== $realRoot || !is_dir($realPluginDirectory)) {
                throw new RuntimeException('The runtime-owned plugin database directory is unsafe.');
            }
        }

        $path = $pluginDirectory . DIRECTORY_SEPARATOR . 'database.sqlite';
        // Core never creates or opens this file. Reconfiguration may occur after
        // the runtime has provisioned it, but symlinks and multiply-linked files
        // are rejected so a path cannot alias another plugin or host-owned file.
        if (is_link($path)) {
            throw new RuntimeException('Plugin database path must not be a symbolic link.');
        }
        if (file_exists($path)) {
            $stat = @lstat($path);
            if (!is_file($path) || !is_array($stat) || (int) ($stat['nlink'] ?? 0) !== 1) {
                throw new RuntimeException('The plugin SQLite database path is not a safe, singly-linked regular file.');
            }
        }

        $connection = [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
        ];

        $this->storeConfiguration($plugin, 'sqlite', $connection);
    }

    /**
     * Configure a plugin-owned MySQL/MariaDB database. The supplied account
     * must be restricted to that plugin's database by the database operator.
     */
    public function configureMysql(
        string $plugin,
        string $host,
        int $port,
        string $database,
        string $username,
        string $password
    ): void {
        $this->withLifecycleLock(fn () => $this->configureMysqlUnlocked($plugin, $host, $port, $database, $username, $password));
    }

    private function configureMysqlUnlocked(
        string $plugin,
        string $host,
        int $port,
        string $database,
        string $username,
        string $password
    ): void {
        $this->assertApplicationPlugin($plugin);

        if (
            !self::isValidDatabaseHost($host)
            || $port < 1 || $port > 65535
            || preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $database) !== 1
            || preg_match('/\A[A-Za-z0-9_.@%-]{1,128}\z/D', $username) !== 1
            || $password === ''
            || strlen($password) > 4096
            || str_contains($password, "\0")
        ) {
            throw new InvalidArgumentException('The plugin MySQL connection details are invalid.');
        }

        $connection = [
            'driver' => 'mysql',
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'password' => $password,
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => [],
        ];

        $this->storeConfiguration($plugin, 'mysql', $connection);
    }

    /** @return array<int, string> */
    public function configuredPlugins(): array
    {
        return DB::table(self::REGISTRY_TABLE)
            ->where('requires_reconfirmation', false)
            ->orderBy('plugin_name')
            ->pluck('plugin_name')
            ->all();
    }

    /** Return all retained database records, including those requiring reconfirmation. */
    public function allConfiguredPlugins(): array
    {
        return DB::table(self::REGISTRY_TABLE)
            ->orderBy('plugin_name')
            ->pluck('plugin_name')
            ->all();
    }

    /**
     * Keep encrypted credentials and database data, but prevent a newly uploaded
     * package from silently inheriting credentials configured for previous code.
     * The caller must hold the shared plugin lifecycle lock.
     */
    public function markCredentialsForReconfirmation(string $plugin): void
    {
        $this->assertPluginName($plugin);

        DB::table(self::REGISTRY_TABLE)
            ->where('plugin_name', $plugin)
            ->update([
                'requires_reconfirmation' => true,
                'verified_at' => null,
                'updated_at' => now(),
            ]);
    }

    public function isConfigured(string $plugin): bool
    {
        $this->assertPluginName($plugin);

        return DB::table(self::REGISTRY_TABLE)
            ->where('plugin_name', $plugin)
            ->where('requires_reconfirmation', false)
            ->exists();
    }

    /**
     * Store credentials for later delivery to the isolated plugin runtime.
     *
     * Core deliberately does not open plugin database connections. A future
     * runtime credential broker must verify connectivity from the plugin's
     * isolated execution boundary and report that verification separately.
     */
    /**
     * Accept an IP literal or a conventional DNS hostname only. Network
     * reachability and destination policy are enforced by the isolated runtime,
     * never by opening a connection from Core.
     */
    private static function isValidDatabaseHost(string $host): bool
    {
        if ($host === '' || strlen($host) > 255 || trim($host) !== $host) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (strtolower($host) === 'localhost') {
            return true;
        }

        if (preg_match('/\A(?=.{1,253}\z)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*\z/D', $host) !== 1) {
            return false;
        }

        // Reject malformed dotted-quad strings rather than treating them as DNS.
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || preg_match('/\A[0-9.]+\z/D', $host) !== 1;
    }

    private function storeConfiguration(string $plugin, string $driver, array $connection): void
    {
        $now = now();
        $encryptedConfig = Crypt::encryptString(json_encode($connection, JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($plugin, $driver, $encryptedConfig, $now): void {
            // The unique insert establishes the row. The following single UPDATE
            // increments the version in the database, avoiding read/increment/write
            // races even on SQLite where SELECT FOR UPDATE is not a row lock.
            DB::table(self::REGISTRY_TABLE)->insertOrIgnore([
                'plugin_name' => $plugin,
                'driver' => $driver,
                'credential_version' => 0,
                'encrypted_config' => $encryptedConfig,
                'verified_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $updated = DB::table(self::REGISTRY_TABLE)
                ->where('plugin_name', $plugin)
                ->update([
                    'driver' => $driver,
                    'credential_version' => DB::raw('credential_version + 1'),
                    'encrypted_config' => $encryptedConfig,
                    'verified_at' => null,
                    'requires_reconfirmation' => false,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                throw new RuntimeException('Unable to update the plugin database registry record.');
            }

            $credentialVersion = (int) DB::table(self::REGISTRY_TABLE)
                ->where('plugin_name', $plugin)
                ->value('credential_version');

            app(PluginRuntimeRegistry::class)->invalidateForCredentialChange($plugin, $credentialVersion);
        }, 5);
    }

    /**
     * Serialize database configuration with package upload and code removal.
     * This lock is process-shared and intentionally covers manifest validation
     * through the database registry update.
     */
    private function withLifecycleLock(callable $callback): void
    {
        $storageApp = storage_path('app');
        $privateApp = storage_path('app/private');
        $lockDir = $privateApp . DIRECTORY_SEPARATOR . 'plugin-install-locks';

        if (is_link(base_path('storage')) || is_link($storageApp) || is_link($privateApp) || is_link($lockDir)) {
            throw new RuntimeException('Plugin lifecycle lock storage is unsafe.');
        }

        File::ensureDirectoryExists($lockDir, 0700, true);
        @chmod($lockDir, 0700);

        $realPrivateApp = realpath($privateApp);
        $realLockDir = realpath($lockDir);
        if (
            $realPrivateApp === false
            || $realLockDir === false
            || dirname($realLockDir) !== $realPrivateApp
        ) {
            throw new RuntimeException('Plugin lifecycle lock storage escaped its private directory.');
        }

        $lockPath = $realLockDir . DIRECTORY_SEPARATOR . 'install.lock';
        if (is_link($lockPath)) {
            throw new RuntimeException('Plugin lifecycle lock file is unsafe.');
        }

        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            throw new RuntimeException('Plugin lifecycle lock is unavailable.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire the plugin lifecycle lock.');
            }

            $callback();
        } finally {
            if (is_resource($handle)) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    private function assertApplicationPlugin(string $plugin): void
    {
        $this->assertPluginName($plugin);

        $pluginsRoot = base_path('plugins');
        $directory = $pluginsRoot . DIRECTORY_SEPARATOR . $plugin;
        $manifestPath = $directory . DIRECTORY_SEPARATOR . 'plugin.json';

        if (is_link($pluginsRoot) || !is_dir($pluginsRoot)
            || is_link($directory) || !is_dir($directory)
            || !is_file($manifestPath) || is_link($manifestPath)) {
            throw new InvalidArgumentException('The plugin manifest does not exist or is unsafe.');
        }

        $realPluginsRoot = realpath($pluginsRoot);
        $realDirectory = realpath($directory);
        $realManifest = realpath($manifestPath);
        if ($realPluginsRoot === false || $realDirectory === false || $realManifest === false
            || !str_starts_with($realDirectory, rtrim($realPluginsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || dirname($realManifest) !== $realDirectory) {
            throw new InvalidArgumentException('The plugin manifest path is outside the plugin directory.');
        }

        try {
            $manifest = json_decode((string) file_get_contents($realManifest), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('The plugin manifest is invalid.');
        }

        if (!is_array($manifest)
            || ($manifest['name'] ?? null) !== $plugin
            || ($manifest['type'] ?? null) !== 'plugin') {
            throw new InvalidArgumentException('Dedicated application databases require a matching application plugin manifest.');
        }
    }

    /**
     * Reject symlinks in every existing component of an absolute host path.
     * This avoids trusting a canonical target reached through an administrator-
     * supplied symlink alias (including aliases with a trailing slash).
     */
    private static function pathContainsSymbolicLink(string $path): bool
    {
        $path = rtrim($path, DIRECTORY_SEPARATOR);
        if ($path === '') {
            $path = DIRECTORY_SEPARATOR;
        }

        $cursor = DIRECTORY_SEPARATOR;
        foreach (array_filter(explode(DIRECTORY_SEPARATOR, ltrim($path, DIRECTORY_SEPARATOR)), 'strlen') as $segment) {
            if ($segment === '.' || $segment === '..') {
                return true;
            }

            $cursor = rtrim($cursor, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $segment;
            if (is_link($cursor)) {
                return true;
            }
        }

        return false;
    }

    private function assertPluginName(string $plugin): void
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) !== 1) {
            throw new InvalidArgumentException('The plugin name is invalid.');
        }
    }

}
