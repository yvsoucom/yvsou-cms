<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_registrations', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin_slug', 64);
            $table->char('key_id', 32)->unique();
            $table->string('public_key', 128);
            $table->string('deployment_type', 16);
            $table->string('status', 16)->default('pending');
            $table->json('approved_scopes')->nullable();
            $table->json('runtime_metadata')->nullable();
            $table->string('observed_ip', 45)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['plugin_slug', 'status']);
            $table->index(['deployment_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_registrations');
    }
};
