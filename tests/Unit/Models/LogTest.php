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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LogTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_persists_using_the_migration_primary_key_and_column_names(): void
    {
        $log = Log::query()->create([
            'userid' => '17',
            'dtime' => '2026-02-03 04:05:06',
            'type' => 'audit',
            'contents' => 'created record',
            'where' => 'admin',
            'fromUser' => 'alice@example.test',
            'toUser' => 'bob@example.test',
            'msgtype' => 'notification',
            'creattime' => '1760000000',
        ]);

        $fresh = $log->fresh();

        self::assertGreaterThan(0, $fresh->logid);
        self::assertSame('logid', $fresh->getKeyName());
        self::assertIsInt($fresh->userid);
        self::assertInstanceOf(Carbon::class, $fresh->dtime);
        self::assertSame('2026-02-03 04:05:06', $fresh->dtime->format('Y-m-d H:i:s'));
        self::assertSame(1760000000, $fresh->creattime);
        self::assertSame('alice@example.test', $fresh->fromUser);
        self::assertSame('bob@example.test', $fresh->toUser);
    }
}
