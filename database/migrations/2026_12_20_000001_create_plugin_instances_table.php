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
        Schema::create('plugin_instances', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin_id', 64)->unique();
            $table->string('runtime_driver', 32)->default('systemd');
            $table->string('desired_state', 16)->default('stopped');
            $table->string('observed_state', 16)->default('unknown');
            $table->string('base_url', 512)->nullable();
            $table->timestamp('health_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['desired_state', 'observed_state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_instances');
    }
};
