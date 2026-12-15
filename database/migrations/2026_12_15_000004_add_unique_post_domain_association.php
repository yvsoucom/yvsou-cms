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

return new class extends Migration {
    /**
     * Enforce one association per post and domain.
     *
     * Existing duplicate data is deliberately not deleted automatically:
     * operators must resolve it explicitly before this migration can proceed.
     */
    public function up(): void
    {
        $duplicate = DB::table('domain_post_ids')
            ->select('postid', 'groupid')
            ->selectRaw('COUNT(*) AS duplicate_count')
            ->groupBy('postid', 'groupid')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate !== null) {
            throw new RuntimeException(
                'Cannot add the unique domain_post_ids(postid, groupid) constraint: '
                .'duplicate association exists for postid='.$duplicate->postid
                .' and groupid='.$duplicate->groupid
                .'. Resolve duplicate rows explicitly, then rerun migrations.'
            );
        }

        Schema::table('domain_post_ids', function (Blueprint $table): void {
            $table->unique(['postid', 'groupid'], 'domain_post_ids_postid_groupid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('domain_post_ids', function (Blueprint $table): void {
            $table->dropUnique('domain_post_ids_postid_groupid_unique');
        });
    }
};
