<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\PluginDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class PluginDatabaseManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_database_path_is_reserved_without_core_file_creation(): void
    {
        $plugin = 'PluginDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        $runtimeRoot = sys_get_temp_dir() . '/yvsou-plugin-runtime-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($runtimeRoot, 0700, true);
        config(['plugin_supervisor.sqlite_root' => $runtimeRoot]);
        $path = $runtimeRoot . '/' . $plugin . '/database.sqlite';
        $manager = app(PluginDatabaseManager::class);

        try {
            $manager->configureSqlite($plugin);

            self::assertFileDoesNotExist($path, 'Core must not create the runtime-owned SQLite database file.');
            self::assertFalse(str_starts_with($path, public_path()));
            self::assertTrue($manager->isConfigured($plugin));
            $stored = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            self::assertNotNull($stored);
            self::assertStringNotContainsString($path, $stored->encrypted_config);
            self::assertNull($stored->verified_at, 'Core must not claim that plugin database connectivity was verified.');
            self::assertSame(1, (int) $stored->credential_version);
            $runtime = DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->first();
            self::assertNotNull($runtime);
            self::assertSame('disabled', $runtime->desired_state);
            self::assertSame(1, (int) $runtime->generation);
            self::assertSame(1, (int) $runtime->credential_version);
            self::assertNull($runtime->verified_at);

            // Reconfiguration rotates the credential version and invalidates verification.
            $manager->configureSqlite($plugin);
            $rotated = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            self::assertSame(2, (int) $rotated->credential_version);
            self::assertNull($rotated->verified_at);
            $invalidated = DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->first();
            self::assertSame(2, (int) $invalidated->generation);
            self::assertSame(2, (int) $invalidated->credential_version);
            self::assertSame('disabled', $invalidated->desired_state);
            self::assertSame('unknown', $invalidated->observed_state);
            self::assertNull($invalidated->supervisor_instance_id);
            self::assertNull($invalidated->verified_at);
            self::assertNull($invalidated->verification_expires_at);

            // Code removal preserves the encrypted record but blocks automatic
            // credential reuse until an administrator explicitly reconfigures it.
            $manager->markCredentialsForReconfirmation($plugin);
            self::assertFalse($manager->isConfigured($plugin));
            self::assertContains($plugin, $manager->allConfiguredPlugins());

            $manager->configureSqlite($plugin);
            self::assertTrue($manager->isConfigured($plugin));
            $reconfirmed = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            self::assertSame(3, (int) $reconfirmed->credential_version);
            self::assertFalse((bool) $reconfirmed->requires_reconfirmation);
        } finally {
            File::deleteDirectory($directory);
            File::deleteDirectory($runtimeRoot);
            foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }
        }
    }


    public function test_sqlite_database_path_rejects_symbolic_links_and_hard_links(): void
    {
        $plugin = 'LinkedPluginDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        $runtimeRoot = sys_get_temp_dir() . '/yvsou-plugin-runtime-' . bin2hex(random_bytes(6));
        $databaseDirectory = $runtimeRoot . '/' . $plugin;
        $databasePath = $databaseDirectory . '/database.sqlite';
        $outsidePath = sys_get_temp_dir() . '/' . $plugin . '-outside.sqlite';

        File::ensureDirectoryExists($directory);
        File::ensureDirectoryExists($databaseDirectory, 0700, true);
        config(['plugin_supervisor.sqlite_root' => $runtimeRoot]);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        File::put($outsidePath, 'outside-owned-data');

        try {
            if (!@link($outsidePath, $databasePath)) {
                $this->markTestSkipped('Hard links are not available in this test environment.');
            }

            try {
                app(PluginDatabaseManager::class)->configureSqlite($plugin);
                self::fail('A multiply-linked database path must be rejected.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('singly-linked regular file', $exception->getMessage());
            }

            self::assertSame('outside-owned-data', File::get($outsidePath));
            self::assertFileExists($databasePath);
        } finally {
            if (file_exists($databasePath) || is_link($databasePath)) {
                unlink($databasePath);
            }
            File::delete($outsidePath);
            File::deleteDirectory($runtimeRoot);
            File::deleteDirectory($directory);
        }
    }

    public function test_sqlite_configuration_fails_closed_without_runtime_owned_root(): void
    {
        $plugin = 'NoRuntimeRoot' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        config(['plugin_supervisor.sqlite_root' => null]);

        try {
            $this->expectException(\RuntimeException::class);
            app(PluginDatabaseManager::class)->configureSqlite($plugin);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_sqlite_configuration_rejects_a_symlinked_runtime_root(): void
    {
        $plugin = 'SymlinkRuntimeRoot' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        $realRoot = sys_get_temp_dir() . '/yvsou-plugin-runtime-real-' . bin2hex(random_bytes(6));
        $linkRoot = sys_get_temp_dir() . '/yvsou-plugin-runtime-link-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($directory);
        File::ensureDirectoryExists($realRoot, 0700, true);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            if (!@symlink($realRoot, $linkRoot)) {
                $this->markTestSkipped('Symbolic links are not available in this test environment.');
            }

            config(['plugin_supervisor.sqlite_root' => $linkRoot]);
            try {
                app(PluginDatabaseManager::class)->configureSqlite($plugin);
                self::fail('A symlinked runtime root must be rejected.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('runtime SQLite root', $exception->getMessage());
            }
        } finally {
            if (is_link($linkRoot)) {
                unlink($linkRoot);
            }
            File::deleteDirectory($realRoot);
            File::deleteDirectory($directory);
        }
    }

    public function test_mysql_credentials_are_saved_without_core_connectivity_check(): void
    {
        $plugin = 'UnverifiedMysqlTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            app(PluginDatabaseManager::class)->configureMysql(
                $plugin,
                '127.0.0.1',
                1,
                'isolated_plugin_db',
                'isolated_plugin_user',
                'test-password'
            );

            $stored = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            self::assertNotNull($stored);
            self::assertSame('mysql', $stored->driver);
            self::assertSame(1, (int) $stored->credential_version);
            self::assertNull($stored->verified_at);
            self::assertStringNotContainsString('test-password', $stored->encrypted_config);
            self::assertSame(
                'test-password',
                json_decode(Crypt::decryptString($stored->encrypted_config), true, 32, JSON_THROW_ON_ERROR)['password']
            );

            app(PluginDatabaseManager::class)->configureMysql(
                $plugin,
                '127.0.0.1',
                1,
                'isolated_plugin_db',
                'isolated_plugin_user',
                'rotated-password'
            );

            $rotated = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            $runtime = DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->first();
            self::assertSame(2, (int) $rotated->credential_version);
            self::assertNull($rotated->verified_at);
            self::assertSame(2, (int) $runtime->credential_version);
            self::assertSame(2, (int) $runtime->generation);
            self::assertSame('disabled', $runtime->desired_state);
            self::assertNull($runtime->verified_at);

            self::assertFileExists(storage_path('app/private/plugin-install-locks/install.lock'));
        } finally {
            DB::table('plugin_database_connections')->where('plugin_name', $plugin)->delete();
            File::deleteDirectory($directory);
        }
    }

    public function test_mysql_configuration_rejects_unsafe_host_username_and_empty_password(): void
    {
        $plugin = 'InvalidMysqlFields' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        $manager = app(PluginDatabaseManager::class);
        $invalidConfigurations = [
            ['db..example.com', 'plugin_user', 'secret'],
            ['db.example.com.', 'plugin_user', 'secret'],
            ['999.999.999.999', 'plugin_user', 'secret'],
            ['db.example.com', "plugin\nuser", 'secret'],
            ['db.example.com', 'plugin_user', ''],
            ['db.example.com', 'plugin_user', "bad\0password"],
        ];

        try {
            foreach ($invalidConfigurations as [$host, $username, $password]) {
                try {
                    $manager->configureMysql($plugin, $host, 3306, 'plugin_db', $username, $password);
                    self::fail('Unsafe MySQL connection fields must be rejected.');
                } catch (\InvalidArgumentException) {
                    self::assertFalse($manager->isConfigured($plugin));
                }
            }
        } finally {
            DB::table('plugin_database_connections')->where('plugin_name', $plugin)->delete();
            File::deleteDirectory($directory);
        }
    }

    public function test_database_configuration_rejects_manifest_name_mismatch(): void
    {
        $plugin = 'ManifestMismatch' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => 'AnotherPlugin',
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->expectException(\InvalidArgumentException::class);
            app(PluginDatabaseManager::class)->configureSqlite($plugin);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_database_configuration_rejects_theme_plugins(): void
    {
        $plugin = 'ThemeDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'theme',
        ]));

        try {
            $this->expectException(\InvalidArgumentException::class);
            app(PluginDatabaseManager::class)->configureSqlite($plugin);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_invalid_mysql_configuration_is_rejected_before_registry_write(): void
    {
        $plugin = 'BadMysqlDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            try {
                app(PluginDatabaseManager::class)->configureMysql($plugin, 'db.example.com', 3306, 'core; DROP TABLE users', 'plugin_user', 'secret');
                self::fail('Invalid database name should be rejected.');
            } catch (\InvalidArgumentException) {
                self::assertFalse(app(PluginDatabaseManager::class)->isConfigured($plugin));
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
