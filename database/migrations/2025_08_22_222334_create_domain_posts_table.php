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
        MigrationTableOwnership::createIfMissing(__FILE__, 'domain_posts', function (): void {
            Schema::create('domain_posts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('post_title', 220);
                $table->unsignedBigInteger('post_author');
                $table->unsignedBigInteger('revised_author')->nullable();
                $table->longText('post_content');
                $table->dateTime('post_date');
                $table->dateTime('updated_at')->nullable();
                $table->string('ip', 15);
                $table->char('md5code', 32);  // No index, plain column

                $table->unsignedInteger('post_status')->default(0)
                    ->comment('0 publish, 1 Audit, 2 legacy non-public status; domain association trash is stored in domain_post_ids.isTrash');
                $table->string('rights', 10)->default('44444');
                $table->string('comment_rights', 20)->default('66666');
                $table->tinyInteger('canzip')->nullable();
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationTableOwnership::dropIfOwned(__FILE__, 'domain_posts');
    }
};
