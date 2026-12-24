<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('api_tokens') && !Schema::hasColumn('api_tokens', 'audience')) {
            Schema::table('api_tokens', fn (Blueprint $table) => $table->string('audience', 64)->nullable()->index());
        }
    }
    public function down(): void {
        if (Schema::hasTable('api_tokens') && Schema::hasColumn('api_tokens', 'audience')) {
            Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('audience'));
        }
    }
};
