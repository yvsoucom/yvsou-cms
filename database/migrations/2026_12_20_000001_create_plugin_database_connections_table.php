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

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plugin_database_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('plugin_name', 64)->unique();
            $table->string('driver', 16);
            // Incremented whenever credentials or database endpoint settings change.
            $table->unsignedInteger('credential_version')->default(0);
            // The full connection payload, including any password, is encrypted
            // with the application's encryption key before it reaches this column.
            $table->longText('encrypted_config');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_database_connections');
    }
};
