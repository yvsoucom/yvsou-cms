<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\MigrationTableOwnership;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class MigrationTableOwnershipTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_drops_a_table_created_and_registered_by_the_migration(): void
    {
        $migration = '/database/migrations/2026_12_15_100001_create_owned_test_table.php';

        $created = MigrationTableOwnership::createIfMissing(
            $migration,
            'ownership_created_test',
            function (): void {
                Schema::create('ownership_created_test', function (Blueprint $table): void {
                    $table->id();
                });
            }
        );

        self::assertTrue($created);
        self::assertTrue(Schema::hasTable('ownership_created_test'));
        self::assertTrue(MigrationTableOwnership::dropIfOwned($migration, 'ownership_created_test'));
        self::assertFalse(Schema::hasTable('ownership_created_test'));
        self::assertFalse(MigrationTableOwnership::dropIfOwned($migration, 'ownership_created_test'));
    }

    #[Test]
    public function it_preserves_a_table_that_existed_before_the_migration(): void
    {
        $migration = '/database/migrations/2026_12_15_100002_create_existing_test_table.php';

        Schema::create('ownership_existing_test', function (Blueprint $table): void {
            $table->id();
        });

        $created = MigrationTableOwnership::createIfMissing(
            $migration,
            'ownership_existing_test',
            function (): void {
                throw new RuntimeException('The create callback must not run for an existing table.');
            }
        );

        self::assertFalse($created);
        self::assertFalse(MigrationTableOwnership::dropIfOwned($migration, 'ownership_existing_test'));
        self::assertTrue(Schema::hasTable('ownership_existing_test'));

        Schema::dropIfExists('ownership_existing_test');
    }

    #[Test]
    public function it_preserves_tables_without_a_matching_ownership_record(): void
    {
        $migration = '/database/migrations/2026_12_15_100003_create_untracked_test_table.php';

        Schema::create('ownership_untracked_test', function (Blueprint $table): void {
            $table->id();
        });

        self::assertFalse(MigrationTableOwnership::dropIfOwned($migration, 'ownership_untracked_test'));
        self::assertTrue(Schema::hasTable('ownership_untracked_test'));

        Schema::dropIfExists('ownership_untracked_test');
    }

    #[Test]
    public function it_removes_the_ownership_record_when_table_creation_fails(): void
    {
        $migration = '/database/migrations/2026_12_15_100004_create_failed_test_table.php';

        try {
            MigrationTableOwnership::createIfMissing(
                $migration,
                'ownership_failed_test',
                function (): void {
                    throw new RuntimeException('Expected test failure.');
                }
            );
            self::fail('The create callback exception should be rethrown.');
        } catch (RuntimeException $exception) {
            self::assertSame('Expected test failure.', $exception->getMessage());
        }

        self::assertFalse(MigrationTableOwnership::dropIfOwned($migration, 'ownership_failed_test'));
        self::assertFalse(Schema::hasTable('ownership_failed_test'));
    }

    #[Test]
    public function it_preserves_a_table_with_only_a_pending_creation_record(): void
    {
        $migration = '2026_12_15_100005_create_pending_test_table.php';
        $table = 'ownership_pending_test';
        $key = hash('sha256', $migration . "\0" . $table);

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
        });

        DB::table('yvsou_migration_table_ownership')->insert([
            'ownership_key' => $key,
            'migration' => $migration,
            'table_name' => $table,
            'status' => 'pending',
        ]);

        self::assertFalse(MigrationTableOwnership::dropIfOwned('/database/migrations/' . $migration, $table));
        self::assertTrue(Schema::hasTable($table));

        Schema::dropIfExists($table);
        DB::table('yvsou_migration_table_ownership')->where('ownership_key', $key)->delete();
    }

}
