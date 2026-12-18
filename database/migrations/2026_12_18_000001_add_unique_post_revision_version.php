<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    /**
     * Enforce a unique, monotonically allocated revision number per post.
     *
     * Duplicate legacy data is not modified automatically. Resolve it
     * explicitly before applying this migration.
     */
    public function up(): void
    {
        $duplicate = DB::table('post_reversions')
            ->select('postid', 'version')
            ->selectRaw('COUNT(*) AS duplicate_count')
            ->groupBy('postid', 'version')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate !== null) {
            throw new RuntimeException(
                'Cannot add the unique post_reversions(postid, version) constraint: '
                .'duplicate revision exists for postid='.$duplicate->postid
                .' and version='.$duplicate->version
                .'. Resolve duplicate rows explicitly, then rerun migrations.'
            );
        }

        Schema::table('post_reversions', function (Blueprint $table): void {
            $table->unique(['postid', 'version'], 'post_reversions_postid_version_unique');
        });
    }

    public function down(): void
    {
        Schema::table('post_reversions', function (Blueprint $table): void {
            $table->dropUnique('post_reversions_postid_version_unique');
        });
    }
};
