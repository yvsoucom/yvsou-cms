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
use RuntimeException;
use Throwable;

final class PluginDatabaseManager
{
    private const REGISTRY_TABLE = 'plugin_database_connections';

    /**
     * Configure an application plugin with a private SQLite database.
     * The database file is never placed below public/.
     */
    public function configureSqlite(string $plugin): string
    {
        $this->assertApplicationPlugin($plugin);

        $privateRoot = storage_path('app/private');
        $directory = $privateRoot . DIRECTORY_SEPARATOR . 'plugin-databases';

        if (is_link(storage_path('app')) || is_link($privateRoot) || is_link($directory)) {
            throw new RuntimeException('Plugin database storage must not use symbolic links.');
        }

        File::ensureDirectoryExists($directory, 0700, true);
        @chmod($privateRoot, 0700);
        @chmod($directory, 0700);

        $realPrivateRoot = realpath($privateRoot);
        $realDirectory = realpath($directory);
        if (
            $realPrivateRoot === false
            || $realDirectory === false
            || !str_starts_with($realDirectory, $realPrivateRoot . DIRECTORY_SEPARATOR)
        ) {
            throw new RuntimeException('Plugin database storage is outside the private application directory.');
        }

        $path = $realDirectory . DIRECTORY_SEPARATOR . $plugin . '.sqlite';
        if (is_link($path)) {
            throw new RuntimeException('Plugin database path must not be a symbolic link.');
        }

        if (!File::exists($path) && !touch($path)) {
            throw new RuntimeException('Unable to create the plugin SQLite database.');
        }
        @chmod($path, 0600);

        $connection = [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
        ];

        return $this->verifyAndStore($plugin, 'sqlite', $connection);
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
    ): string {
        $this->assertApplicationPlugin($plugin);

        if (
            $host === '' || strlen($host) > 255
            || filter_var($host, FILTER_VALIDATE_IP) === false
                && preg_match('/\A(?=.{1,253}\z)[A-Za-z0-9.-]+\z/D', $host) !== 1
            || $port < 1 || $port > 65535
            || preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $database) !== 1
            || $username === '' || strlen($username) > 128
            || strlen($password) > 4096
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

        return $this->verifyAndStore($plugin, 'mysql', $connection);
    }

    /**
     * Return the deterministic Laravel connection name after loading its
     * encrypted configuration from Core's private registry.
     */
    public function connectionName(string $plugin): string
    {
        $this->assertPluginName($plugin);

        $record = DB::table(self::REGISTRY_TABLE)
            ->where('plugin_name', $plugin)
            ->first();

        if ($record === null) {
            throw new RuntimeException('No dedicated database is configured for this plugin.');
        }

        $connection = json_decode(Crypt::decryptString($record->encrypted_config), true);
        if (!is_array($connection) || ($connection['driver'] ?? null) !== $record->driver) {
            throw new RuntimeException('The stored plugin database configuration is invalid.');
        }

        $name = $this->connectionNameFor($plugin);
        config(['database.connections.' . $name => $connection]);
        DB::purge($name);

        return $name;
    }

    /** @return array<int, string> */
    public function configuredPlugins(): array
    {
        return DB::table(self::REGISTRY_TABLE)
            ->orderBy('plugin_name')
            ->pluck('plugin_name')
            ->all();
    }

    public function isConfigured(string $plugin): bool
    {
        $this->assertPluginName($plugin);

        return DB::table(self::REGISTRY_TABLE)
            ->where('plugin_name', $plugin)
            ->exists();
    }

    private function verifyAndStore(string $plugin, string $driver, array $connection): string
    {
        $name = $this->connectionNameFor($plugin);
        config(['database.connections.' . $name => $connection]);
        DB::purge($name);

        try {
            DB::connection($name)->getPdo();

            $createdAt = DB::table(self::REGISTRY_TABLE)
                ->where('plugin_name', $plugin)
                ->value('created_at') ?? now();

            DB::table(self::REGISTRY_TABLE)->updateOrInsert(
                ['plugin_name' => $plugin],
                [
                    'driver' => $driver,
                    'encrypted_config' => Crypt::encryptString(json_encode($connection, JSON_THROW_ON_ERROR)),
                    'verified_at' => now(),
                    'updated_at' => now(),
                    'created_at' => $createdAt,
                ]
            );
        } catch (Throwable $exception) {
            DB::purge($name);
            config(['database.connections.' . $name => null]);
            throw new RuntimeException('The dedicated plugin database could not be verified; its configuration was not saved.', 0, $exception);
        }

        return $name;
    }

    private function assertApplicationPlugin(string $plugin): void
    {
        $this->assertPluginName($plugin);

        $directory = base_path('plugins/' . $plugin);
        $manifestPath = $directory . DIRECTORY_SEPARATOR . 'plugin.json';
        if (is_link($directory) || !is_file($manifestPath) || is_link($manifestPath)) {
            throw new InvalidArgumentException('The plugin manifest does not exist or is unsafe.');
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($manifest) || ($manifest['type'] ?? null) !== 'plugin') {
            throw new InvalidArgumentException('Dedicated application databases can only be configured for application plugins.');
        }
    }

    private function assertPluginName(string $plugin): void
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) !== 1) {
            throw new InvalidArgumentException('The plugin name is invalid.');
        }
    }

    private function connectionNameFor(string $plugin): string
    {
        return 'plugin_' . substr(hash('sha256', $plugin), 0, 24);
    }
}
