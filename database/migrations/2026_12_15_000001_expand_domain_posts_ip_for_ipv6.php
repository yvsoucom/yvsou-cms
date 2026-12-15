<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    /**
     * Expand post IP storage to support the maximum textual IPv6 address length.
     */
    public function up(): void
    {
        Schema::table('domain_posts', function (Blueprint $table): void {
            $table->string('ip', 45)->change();
        });
    }

    /**
     * Restore the legacy width. Existing IPv6 values may be truncated by a rollback,
     * so back up the database before rolling this migration back.
     */
    public function down(): void
    {
        Schema::table('domain_posts', function (Blueprint $table): void {
            $table->string('ip', 15)->change();
        });
    }
};
