<?php
/**
 * SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * @created 2025-08-23
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * License: Dual Licensed – GPLv3 or Commercial
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Support\MigrationTableOwnership;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationTableOwnership::createIfMissing(__FILE__, 'cache', function (): void {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary(); // primary key
                $table->mediumText('value');      // cached data
                $table->integer('expiration');    // timestamp for expiration
            });
        });

        // For Redis, Memcached, File: No migration needed, Laravel handles these automatically.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationTableOwnership::dropIfOwned(__FILE__, 'cache');
    }
};

