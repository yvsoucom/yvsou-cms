<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\UserLog;
use Carbon\\Carbon;
use Tests\\TestCase;

final class UserLogTest extends TestCase
{
    public function test_user_log_uses_a_non_incrementing_legacy_record(): void
    {
        $model = new UserLog();
        self::assertSame('user_logs', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_user_log_casts_date_and_login_counters(): void
    {
        $model = new UserLog();
        $model->fill([
            'userid' => 'user-17',
            'log_type' => 'login',
            'log_date' => '2026-02-03 04:05:06',
            'blog_id' => '9',
            'loginfailnum' => '2',
            'floginsum' => '7',
        ]);
        self::assertInstanceOf(Carbon::class, $model->log_date);
        self::assertSame('2026-02-03 04:05:06', $model->log_date->format('Y-m-d H:i:s'));
        self::assertSame(9, $model->blog_id);
        self::assertSame(2, $model->loginfailnum);
        self::assertSame(7, $model->floginsum);
    }
}
