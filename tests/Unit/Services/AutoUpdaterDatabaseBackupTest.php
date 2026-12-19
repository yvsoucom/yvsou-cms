<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AutoUpdaterService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

final class AutoUpdaterDatabaseBackupTest extends TestCase
{
    #[Test]
    public function sqlite_snapshot_is_not_overwritten_by_the_application_database_directory(): void
    {
        $root = sys_get_temp_dir() . '/yvsou-updater-db-' . bin2hex(random_bytes(8));
        $source = $root . '/application';
        $backup = $root . '/backup';
        $databasePath = $source . '/database/database.sqlite';

        mkdir($source . '/database', 0755, true);
        mkdir($backup, 0755, true);
        touch($databasePath);

        $previousDefault = config('database.default');
        $previousDatabase = config('database.connections.sqlite.database');

        try {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $databasePath,
            ]);
            DB::purge('sqlite');

            DB::connection('sqlite')->statement('CREATE TABLE backup_probe (value TEXT NOT NULL)');
            DB::connection('sqlite')->table('backup_probe')->insert(['value' => 'verified-snapshot']);

            $service = app(AutoUpdaterService::class);
            $backupMethod = new ReflectionMethod($service, 'backupDatabase');
            $metadata = $backupMethod->invoke($service, $backup);

            self::assertSame($backup . '/database-backup/database.sqlite', $metadata['path']);

            $copyMethod = new ReflectionMethod($service, 'copyTree');
            $copyMethod->invoke($service, $source, $backup, ['storage', 'node_modules']);

            $snapshot = new \PDO('sqlite:' . $metadata['path']);
            self::assertSame(
                'verified-snapshot',
                $snapshot->query('SELECT value FROM backup_probe')->fetchColumn()
            );
            self::assertFileExists($backup . '/database/database.sqlite');
        } finally {
            DB::purge('sqlite');
            config([
                'database.default' => $previousDefault,
                'database.connections.sqlite.database' => $previousDatabase,
            ]);
            $this->removeDirectory($root);
        }
    }


    #[Test]
    public function application_backup_excludes_the_live_environment_secret_file(): void
    {
        $root = sys_get_temp_dir() . '/yvsou-updater-env-' . bin2hex(random_bytes(8));
        $source = $root . '/application';
        $backup = $root . '/backup';

        mkdir($source, 0700, true);
        mkdir($backup, 0700, true);
        file_put_contents($source . '/.env', "APP_KEY=secret-key\nDB_PASSWORD=secret-password\n");
        file_put_contents($source . '/README.md', "safe application documentation\n");
        chmod($source . '/.env', 0600);

        try {
            $service = app(AutoUpdaterService::class);
            $copyMethod = new ReflectionMethod($service, 'copyTree');
            $copyMethod->invoke($service, $source, $backup, ['.env', 'storage', 'node_modules']);

            self::assertFileDoesNotExist($backup . '/.env');
            self::assertFileExists($backup . '/README.md');

            // A restore from this backup must leave the live .env untouched:
            // the updater does not modify .env, so backing it up is unnecessary.
            file_put_contents($source . '/.env', "APP_KEY=rotated-live-key\n");
            $copyMethod->invoke($service, $backup, $source, ['database-backup', 'backup-manifest']);

            self::assertSame("APP_KEY=rotated-live-key\n", file_get_contents($source . '/.env'));
        } finally {
            $this->removeDirectory($root);
        }
    }


    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $itemPath = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($itemPath) && !is_link($itemPath)) {
                $this->removeDirectory($itemPath);
            } else {
                @unlink($itemPath);
            }
        }

        @rmdir($path);
    }
}
