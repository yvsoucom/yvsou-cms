<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Log;
use Carbon\Carbon;
use Tests\TestCase;

final class LogTest extends TestCase
{
    public function test_log_model_maps_its_legacy_table_and_primary_key(): void
    {
        $model = new Log();
        self::assertSame('logs', $model->getTable());
        self::assertSame('logid', $model->getKeyName());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_log_dates_and_creation_epoch_are_cast_to_domain_types(): void
    {
        $model = new Log();
        $model->fill([
            'userid' => 17,
            'dtime' => '2026-02-03 04:05:06',
            'type' => 'audit',
            'contents' => 'created record',
            'creattime' => '1760000000',
        ]);
        self::assertInstanceOf(Carbon::class, $model->dtime);
        self::assertSame('2026-02-03 04:05:06', $model->dtime->format('Y-m-d H:i:s'));
        self::assertSame(1760000000, $model->creattime);
        self::assertSame(17, $model->userid);
        self::assertContains('fromUser', $model->getFillable());
        self::assertContains('toUser', $model->getFillable());
        self::assertNotContains('fromUserid', $model->getFillable());
    }
}
