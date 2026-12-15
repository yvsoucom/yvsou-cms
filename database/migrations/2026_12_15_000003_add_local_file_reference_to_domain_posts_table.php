<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('domain_posts') && !Schema::hasColumn('domain_posts', 'local_file')) {
            Schema::table('domain_posts', function (Blueprint $table): void {
                $table->string('local_file', 2048)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('domain_posts') && Schema::hasColumn('domain_posts', 'local_file')) {
            Schema::table('domain_posts', function (Blueprint $table): void {
                $table->dropColumn('local_file');
            });
        }
    }
};
