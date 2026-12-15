<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Tracks which legacy create-table migrations actually created their tables.
 *
 * Existing tables are deliberately left unclaimed so rollback cannot delete
 * data that predates the migration. The ledger is infrastructure and is kept
 * after individual migrations roll back.
 */
final class MigrationTableOwnership
{
    private const LEDGER = 'yvsou_migration_table_ownership';

    public static function createIfMissing(string $migrationFile, string $table, Closure $create): bool
    {
        self::ensureLedger();

        if (Schema::hasTable($table)) {
            return false;
        }

        $migration = basename($migrationFile);
        $key = self::ownershipKey($migration, $table);

        // Record intent before DDL so an interrupted migration can safely retry.
        DB::table(self::LEDGER)->updateOrInsert(
            ['ownership_key' => $key],
            ['migration' => $migration, 'table_name' => $table, 'status' => 'pending']
        );

        try {
            $create();
        } catch (Throwable $exception) {
            try {
                DB::table(self::LEDGER)
                    ->where('ownership_key', $key)
                    ->where('status', 'pending')
                    ->delete();
            } catch (Throwable) {
                // Some databases mark the current transaction as failed after
                // a DDL error. Preserve the original creation exception.
            }

            throw $exception;
        }

        DB::table(self::LEDGER)
            ->where('ownership_key', $key)
            ->where('status', 'pending')
            ->update(['status' => 'owned']);

        return true;
    }

    public static function dropIfOwned(string $migrationFile, string $table): bool
    {
        if (!Schema::hasTable(self::LEDGER)) {
            // Older installations may have run this migration before the
            // ownership ledger existed. Preserve untracked tables.
            return false;
        }

        $key = self::ownershipKey(basename($migrationFile), $table);
        $owned = DB::table(self::LEDGER)
            ->where('ownership_key', $key)
            ->where('table_name', $table)
            ->where('status', 'owned')
            ->exists();

        if (!$owned) {
            return false;
        }

        Schema::dropIfExists($table);
        DB::table(self::LEDGER)->where('ownership_key', $key)->delete();

        return true;
    }

    private static function ensureLedger(): void
    {
        if (Schema::hasTable(self::LEDGER)) {
            return;
        }

        Schema::create(self::LEDGER, function ($table): void {
            $table->string('ownership_key', 64)->primary();
            $table->string('migration', 255);
            $table->string('table_name', 128);
            $table->string('status', 16)->default('pending');
        });
    }

    private static function ownershipKey(string $migration, string $table): string
    {
        if ($migration === '' || $table === '') {
            throw new RuntimeException('Migration and table names are required for ownership tracking.');
        }

        return hash('sha256', $migration . "\0" . $table);
    }
}
