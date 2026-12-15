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
    public function up(): void
    {
        Schema::create('domain_trash_batches', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('root_domainid', 600)->index();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->timestamp('created_at');
            $table->timestamp('restored_at')->nullable();
        });

        Schema::create('domain_trash_batch_domains', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('batch_id');
            $table->string('domainid', 600);
            $table->unique(['batch_id', 'domainid'], 'domain_trash_batch_domain_unique');
            $table->foreign('batch_id')
                ->references('id')
                ->on('domain_trash_batches')
                ->cascadeOnDelete();
            $table->index('domainid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_trash_batch_domains');
        Schema::dropIfExists('domain_trash_batches');
    }
};
