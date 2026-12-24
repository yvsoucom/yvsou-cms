<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_instance_credentials', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin', 64);
            $table->string('instance_id', 128);
            $table->char('credential_hash', 64)->unique();
            $table->string('status', 16)->default('active');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['plugin', 'instance_id']);
            $table->index(['plugin', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_instance_credentials');
    }
};
