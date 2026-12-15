<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\Job;
use Tests\\TestCase;

final class JobTest extends TestCase
{
    public function test_job_model_uses_the_queue_jobs_table_without_timestamps(): void
    {
        $model = new Job();
        self::assertSame('jobs', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_queue_attempt_and_schedule_fields_are_cast_to_integers(): void
    {
        $model = new Job();
        $model->fill([
            'queue' => 'emails',
            'payload' => '{"job":"send"}',
            'attempts' => '3',
            'reserved_at' => '1760000000',
            'available_at' => '1760000100',
        ]);
        self::assertSame(3, $model->attempts);
        self::assertSame(1760000000, $model->reserved_at);
        self::assertSame(1760000100, $model->available_at);
        self::assertSame('emails', $model->queue);
    }
}
