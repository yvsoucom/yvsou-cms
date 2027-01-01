<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('api_tokens')) {
            DB::table('api_tokens')->where('type', 'plugin_delegation')->delete();
        }

        Schema::dropIfExists('plugin_instance_credentials');
        Schema::dropIfExists('plugin_instances');

        if (Schema::hasTable('api_tokens')) {
            Schema::table('api_tokens', function (Blueprint $table): void {
                if (Schema::hasColumn('api_tokens', 'instance_id')) {
                    $table->dropIndex(['instance_id']);
                    $table->dropColumn('instance_id');
                }
                if (Schema::hasColumn('api_tokens', 'audience')) {
                    $table->dropIndex(['audience']);
                    $table->dropColumn('audience');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('api_tokens')) {
            Schema::table('api_tokens', function (Blueprint $table): void {
                if (!Schema::hasColumn('api_tokens', 'audience')) {
                    $table->string('audience', 64)->nullable()->index();
                }
                if (!Schema::hasColumn('api_tokens', 'instance_id')) {
                    $table->string('instance_id', 128)->nullable()->index();
                }
            });
        }

        if (!Schema::hasTable('plugin_instances')) {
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

        if (!Schema::hasTable('plugin_instance_credentials')) {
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
    }
};
