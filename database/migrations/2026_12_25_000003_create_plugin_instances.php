<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_instances', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin', 64);
            $table->string('instance_id', 128);
            $table->string('endpoint', 2048);
            $table->string('version', 64)->nullable();
            $table->longText('credential_encrypted')->nullable();
            $table->boolean('enabled')->default(false);
            $table->string('status', 16)->default('registered');
            $table->string('health_status', 16)->default('unknown');
            $table->timestamp('last_health_check_at')->nullable();
            $table->timestamp('last_healthy_at')->nullable();
            $table->unsignedInteger('last_latency_ms')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
            $table->unique(['plugin', 'instance_id']);
            $table->index(['plugin', 'enabled', 'status', 'health_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_instances');
    }
};
