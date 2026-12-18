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

        Schema::table('domain_grant_groups', function (Blueprint $table): void {
            $table->unique(['domainid', 'grant_domain'], 'domain_grant_groups_domainid_grant_domain_unique');
        });
    }

    public function down(): void
    {
        Schema::table('domain_grant_groups', function (Blueprint $table): void {
            $table->dropUnique('domain_grant_groups_domainid_target_hash_unique');\n            $table->dropColumn('grant_domain_hash');
        });

        Schema::table('domain_grant_users', function (Blueprint $table): void {
            $table->dropUnique('domain_grant_users_domainid_userid_unique');
        });
    }
};
