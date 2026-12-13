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

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            return;
        }

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('domain_posts')->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('tmp_file', 500)->nullable();
            $table->timestamps();

            $table->index(['post_id', 'status']);
            $table->index(['requester_id', 'status']);
        });
    }

    public function down(): void
    {
        // Some existing installations may already have a bookings table created
        // outside Laravel's migration history. Since up() deliberately preserves
        // such tables, rollback cannot safely determine who owns the table.
        // Preserve it rather than risk deleting existing booking data.
    }
};
