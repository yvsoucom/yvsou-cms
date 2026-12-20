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
        Schema::table('plugin_runtime_deployments', function (Blueprint $table): void {
            // This is an administrator's requested preference only. It is not
            // proof that a driver is installed, available, or security-ready.
            $table->string('requested_driver', 16)->nullable()->after('observed_state');
        });
    }

    public function down(): void
    {
        Schema::table('plugin_runtime_deployments', function (Blueprint $table): void {
            $table->dropColumn('requested_driver');
        });
    }
};
