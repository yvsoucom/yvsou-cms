<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\JobBatch;
use Tests\\TestCase;

final class JobBatchTest extends TestCase
{
    public function test_job_batch_uses_string_identifiers_and_disables_timestamps(): void
    {
        $model = new JobBatch();
        self::assertSame('job_batches', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_job_batch_counters_and_lifecycle_epochs_are_cast_to_integers(): void
    {
        $model = new JobBatch();
        $model->fill([
            'name' => 'nightly-mail',
            'total_jobs' => '12',
            'pending_jobs' => '5',
            'failed_jobs' => '1',
            'cancelled_at' => '1760000000',
            'finished_at' => '1760000100',
        ]);
        self::assertSame(12, $model->total_jobs);
        self::assertSame(5, $model->pending_jobs);
        self::assertSame(1, $model->failed_jobs);
        self::assertSame(1760000000, $model->cancelled_at);
        self::assertSame(1760000100, $model->finished_at);
    }
}
