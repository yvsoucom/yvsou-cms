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
use App\Support\MigrationTableOwnership;

return new class extends Migration
{
    public function up(): void
    {
        MigrationTableOwnership::createIfMissing(__FILE__, 'bookings', function (): void {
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
        });
    }

    public function down(): void
    {
        MigrationTableOwnership::dropIfOwned(__FILE__, 'bookings');
    }
};
