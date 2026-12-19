<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_runtime_challenges', function (Blueprint $table): void {
            $table->id();
            $table->char('challenge_hash', 64)->unique();
            $table->string('plugin_name', 64);
            $table->unsignedBigInteger('generation');
            $table->char('package_digest', 64);
            $table->unsignedInteger('credential_version');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['plugin_name', 'generation', 'expires_at']);
            $table->index(['consumed_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_runtime_challenges');
    }
};
