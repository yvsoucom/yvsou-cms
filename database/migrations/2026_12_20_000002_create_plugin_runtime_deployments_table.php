<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_runtime_deployments', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin_name', 64)->unique();
            $table->string('desired_state', 24)->default('disabled');
            $table->string('observed_state', 24)->default('absent');
            $table->unsignedBigInteger('generation')->default(0);
            $table->char('package_digest', 64)->nullable();
            $table->string('supervisor_instance_id', 128)->nullable();
            $table->unsignedSmallInteger('protocol_version')->nullable();
            $table->string('runtime_identity', 191)->nullable();
            $table->unsignedInteger('credential_version')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('verification_expires_at')->nullable();
            $table->timestamps();

            $table->index(['desired_state', 'observed_state']);
            $table->index(['plugin_name', 'generation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_runtime_deployments');
    }
};
