<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\UserLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class UserLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_log_persists_language_and_numeric_audit_counters(): void
    {
        $log = UserLog::query()->create([
            'userid' => '42',
            'log_type' => 'login',
            'log_date' => '2026-01-02 03:04:05',
            'ip' => '192.0.2.1',
            'lang' => '30',
            'blog_id' => '9',
            'content' => 'Successful login',
            'where' => 'web',
            'loginfailnum' => '0',
            'floginsum' => '1',
        ]);

        $fresh = $log->fresh();

        self::assertGreaterThan(0, $fresh->id);
        self::assertIsInt($fresh->userid);
        self::assertIsInt($fresh->lang);
        self::assertIsInt($fresh->blog_id);
        self::assertIsInt($fresh->floginsum);
        self::assertSame(30, $fresh->lang);
        self::assertSame('Successful login', $fresh->content);
        self::assertSame('2026-01-02 03:04:05', $fresh->log_date->format('Y-m-d H:i:s'));
    }
}
