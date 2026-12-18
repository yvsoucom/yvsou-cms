<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration {
    public function up(): void
    {
        $duplicateUsers = DB::table('domain_grant_users')
            ->select('domainid', 'userid')
            ->groupBy('domainid', 'userid')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateUsers !== null) {
            throw new RuntimeException(sprintf(
                'Duplicate user grants exist for domain "%s" and user "%s". Resolve duplicates before migrating.',
                $duplicateUsers->domainid,
                $duplicateUsers->userid,
            ));
        }

        $duplicateGroups = DB::table('domain_grant_groups')
            ->select('domainid', 'grant_domain')
            ->groupBy('domainid', 'grant_domain')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateGroups !== null) {
            throw new RuntimeException(sprintf(
                'Duplicate group grants exist for domain "%s" and target "%s". Resolve duplicates before migrating.',
                $duplicateGroups->domainid,
                $duplicateGroups->grant_domain,
            ));
        }

        Schema::table('domain_grant_users', function (Blueprint $table): void {
            $table->unique(['domainid', 'userid'], 'domain_grant_users_domainid_userid_unique');
        });

        // domainid and grant_domain are each up to 600 characters. Indexing
        // both directly exceeds MySQL's portable utf8mb4 index-byte limit.
        // Keep the exact values, but index a SHA-256 digest of the domain/target pair instead.
        Schema::table('domain_grant_groups', function (Blueprint $table): void {
            $table->char('grant_pair_hash', 64)->default(str_repeat('0', 64));
        });

        DB::table('domain_grant_groups')
            ->orderBy('id')
            ->chunkById(500, function ($grants): void {
                foreach ($grants as $grant) {
                    DB::table('domain_grant_groups')
                        ->where('id', $grant->id)
                        ->update(['grant_pair_hash' => hash('sha256', strlen($grant->domainid).':'.$grant->domainid.$grant->grant_domain)]);
                }
            });

        Schema::table('domain_grant_groups', function (Blueprint $table): void {
            $table->unique(
                ['grant_pair_hash'],
                'domain_grant_groups_domainid_target_hash_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('domain_grant_groups', function (Blueprint $table): void {
            $table->dropUnique('domain_grant_groups_domainid_target_hash_unique');
            $table->dropColumn('grant_pair_hash');
        });

        Schema::table('domain_grant_users', function (Blueprint $table): void {
            $table->dropUnique('domain_grant_users_domainid_userid_unique');
        });
    }
};
