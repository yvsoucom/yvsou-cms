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
use Tests\TestCase;

final class PluginDatabaseManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_database_is_created_outside_public_and_registered(): void
    {
        $plugin = 'PluginDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        $path = storage_path('app/private/plugin-databases/' . $plugin . '.sqlite');
        $manager = app(PluginDatabaseManager::class);

        try {
            $connectionName = $manager->configureSqlite($plugin);

            self::assertStringStartsWith('plugin_', $connectionName);
            self::assertFileExists($path);
            self::assertFalse(str_starts_with($path, public_path()));
            self::assertTrue($manager->isConfigured($plugin));
            self::assertSame(1, (int) DB::connection($connectionName)->selectOne('select 1 as result')->result);

            $stored = DB::table('plugin_database_connections')->where('plugin_name', $plugin)->first();
            self::assertNotNull($stored);
            self::assertStringNotContainsString($path, $stored->encrypted_config);
        } finally {
            DB::purge('plugin_' . substr(hash('sha256', $plugin), 0, 24));
            File::deleteDirectory($directory);
            foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }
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
