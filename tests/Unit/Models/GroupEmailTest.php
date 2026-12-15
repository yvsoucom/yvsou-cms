<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\GroupEmail;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GroupEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_email_persists_message_content_and_scheduled_date(): void
    {
        $email = GroupEmail::query()->create([
            'userid_send' => 42,
            'IP' => '192.0.2.1',
            'sDate' => '2026-01-02',
            'title' => 'Group update',
            'header' => 'Hello members',
            'content' => 'The group will meet tomorrow.',
            'emailgroup' => 'root.1',
        ]);

        $fresh = $email->fresh();

        self::assertGreaterThan(0, $fresh->id);
        self::assertSame(42, $fresh->userid_send);
        self::assertSame('Group update', $fresh->title);
        self::assertSame('The group will meet tomorrow.', $fresh->content);
        self::assertInstanceOf(Carbon::class, $fresh->sDate);
        self::assertSame('2026-01-02', $fresh->sDate->format('Y-m-d'));
    }
}
