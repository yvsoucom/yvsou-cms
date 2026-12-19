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
        Schema::table('plugin_database_connections', function (Blueprint $table): void {
            $table->boolean('requires_reconfirmation')->default(false)->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('plugin_database_connections', function (Blueprint $table): void {
            $table->dropColumn('requires_reconfirmation');
        });
    }
};
