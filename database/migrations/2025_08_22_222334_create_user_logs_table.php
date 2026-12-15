<?php
/**
 * SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * @created 2025-08-23
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Support\MigrationTableOwnership;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationTableOwnership::createIfMissing(__FILE__, 'user_logs', function (): void {
            Schema::create('user_logs', function (Blueprint $table) {
                $table->bigIncrements('id'); // auto-increment primary key
                $table->integer('userid');
                $table->string('log_type', 20);
                $table->dateTime('log_date')->index();
                $table->string('ip', 64);
                $table->integer('lang');
                $table->string('content', 568);
                $table->string('where', 20);
                $table->unsignedInteger('loginfailnum')->default(0);
                $table->unsignedInteger('floginsum')->default(0);

                // Composite index for quick lookups
                $table->index(['userid', 'log_type', 'ip'], 'user_type_ip');
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationTableOwnership::dropIfOwned(__FILE__, 'user_logs');
    }
};
