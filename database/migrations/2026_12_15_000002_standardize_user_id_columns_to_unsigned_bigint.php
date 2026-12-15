<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns that store users.id.
     *
     * The nullable flag preserves each legacy column's existing nullability.
     * The legacy type is recorded so rollback can restore the original schema.
     */
    private const USER_ID_COLUMNS = [
        'domain_names' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'domain_managers' => ['userid' => ['nullable' => true, 'legacy' => 'integer']],
        'domain_id_manages' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'domain_grant_users' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'logs' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'user_logs' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'invite_friends' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'domain_unread_subs' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'domain_user_search_keys' => ['userid' => ['nullable' => false, 'legacy' => 'integer']],
        'domain_msg_reads' => ['userid' => ['nullable' => false, 'legacy' => 'unsignedInteger']],
        'domain_upload_attachs' => ['userid' => ['nullable' => false, 'legacy' => 'bigInteger']],
        'domain_msg_centers' => [
            'from_userid' => ['nullable' => false, 'legacy' => 'integer'],
            'to_userid' => ['nullable' => false, 'legacy' => 'integer'],
        ],
        'group_emails' => ['userid_send' => ['nullable' => true, 'legacy' => 'integer']],
    ];

    public function up(): void
    {
        // Validate every target before altering any table. This avoids a partially
        // converted schema on database engines where DDL is not transactional.
        foreach (self::USER_ID_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if ($this->columnExists($table, $column)) {
                    $this->assertNoNegativeUserIds($table, $column);
                }
            }
        }

        foreach (self::USER_ID_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (!$this->columnExists($table, $column)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $definition): void {
                    $blueprint->unsignedBigInteger($column)
                        ->nullable($definition['nullable'])
                        ->change();
                });
            }
        }

        // PostgreSQL has no native unsigned integer types. Enforce the same
        // non-negative invariant at the database level after converting types.
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::USER_ID_COLUMNS as $table => $columns) {
                foreach ($columns as $column => $definition) {
                    if ($this->columnExists($table, $column)) {
                        $this->addPostgresNonNegativeConstraint($table, $column);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Check all rollback ranges first so a rollback cannot stop halfway through.
        foreach (self::USER_ID_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if ($this->columnExists($table, $column)) {
                    $this->assertFitsLegacyType($table, $column, $definition['legacy']);
                }
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::USER_ID_COLUMNS as $table => $columns) {
                foreach ($columns as $column => $definition) {
                    if ($this->columnExists($table, $column)) {
                        $this->dropPostgresNonNegativeConstraint($table, $column);
                    }
                }
            }
        }

        foreach (self::USER_ID_COLUMNS as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (!$this->columnExists($table, $column)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $definition): void {
                    $blueprint->{$definition['legacy']}($column)
                        ->nullable($definition['nullable'])
                        ->change();
                });
            }
        }
    }

    private function addPostgresNonNegativeConstraint(string $table, string $column): void
    {
        $constraint = $this->postgresConstraintName($table, $column);

        $exists = DB::selectOne(
            'SELECT 1 FROM pg_constraint WHERE conname = ? AND conrelid = to_regclass(?)',
            [$constraint, $table]
        );

        if ($exists !== null) {
            return;
        }

        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s >= 0)',
            $this->quotePostgresIdentifier($table),
            $this->quotePostgresIdentifier($constraint),
            $this->quotePostgresIdentifier($column)
        ));
    }

    private function dropPostgresNonNegativeConstraint(string $table, string $column): void
    {
        $constraint = $this->postgresConstraintName($table, $column);

        DB::statement(sprintf(
            'ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s',
            $this->quotePostgresIdentifier($table),
            $this->quotePostgresIdentifier($constraint)
        ));
    }

    private function postgresConstraintName(string $table, string $column): string
    {
        return $table . '_' . $column . '_nonnegative_check';
    }

    private function quotePostgresIdentifier(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    private function columnExists(string $table, string $column): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, $column);
    }

    private function assertNoNegativeUserIds(string $table, string $column): void
    {
        if (DB::table($table)->where($column, '<', 0)->exists()) {
            throw new RuntimeException(
                "Cannot convert {$table}.{$column} to unsignedBigInteger: negative user IDs exist."
            );
        }
    }

    private function assertFitsLegacyType(string $table, string $column, string $legacyType): void
    {
        [$minimum, $maximum] = match ($legacyType) {
            'integer' => ['-2147483648', '2147483647'],
            'unsignedInteger' => ['0', '4294967295'],
            'bigInteger' => ['-9223372036854775808', '9223372036854775807'],
            default => throw new RuntimeException("Unsupported legacy column type: {$legacyType}"),
        };

        $query = DB::table($table);

        if ($query->where($column, '<', $minimum)->exists()) {
            throw new RuntimeException(
                "Cannot roll back {$table}.{$column}: values are below the {$legacyType} range."
            );
        }

        if ($query->where($column, '>', $maximum)->exists()) {
            throw new RuntimeException(
                "Cannot roll back {$table}.{$column}: values exceed the {$legacyType} range."
            );
        }
    }
};
