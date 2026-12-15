<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\GroupEmail;
use Carbon\\Carbon;
use Tests\\TestCase;

final class GroupEmailTest extends TestCase
{
    public function test_group_email_uses_the_expected_table_and_primary_key(): void
    {
        $model = new GroupEmail();
        self::assertSame('group_emails', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_group_email_date_and_message_fields_are_assignable(): void
    {
        $model = new GroupEmail();
        $model->fill([
            'userid_send' => 12,
            'IP' => '127.0.0.1',
            'sDate' => '2026-03-04 05:06:07',
            'title' => 'Notice',
            'header' => 'Group update',
            'content' => 'A message',
            'emailgroup' => 'root.1',
        ]);
        self::assertInstanceOf(Carbon::class, $model->sDate);
        self::assertSame('2026-03-04 05:06:07', $model->sDate->format('Y-m-d H:i:s'));
        self::assertSame('Notice', $model->title);
        self::assertSame('root.1', $model->emailgroup);
    }
}
