<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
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
        MigrationTableOwnership::createIfMissing(__FILE__, 'demo_tasks', function (): void {
            Schema::create('demo_tasks', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->string('status', 20)->default('pending');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
    
                $table->index(['status', 'created_at']);
            });
        });
    }

    public function down(): void
    {
        MigrationTableOwnership::dropIfOwned(__FILE__, 'demo_tasks');
    }
};
