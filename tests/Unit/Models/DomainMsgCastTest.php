<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainMsgCast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainMsgCastTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_message_fields_are_cast_and_persisted(): void
    {
        $message = DomainMsgCast::query()->create([
            'msg_content' => 'System maintenance notice',
            'msg_handled' => '1',
            'lang' => '30',
            'dtime' => '2026-01-02 03:04:05',
        ]);

        $fresh = $message->fresh();

        self::assertSame('System maintenance notice', $fresh->msg_content);
        self::assertIsInt($fresh->msg_handled);
        self::assertIsInt($fresh->lang);
        self::assertSame(1, $fresh->msg_handled);
        self::assertSame(30, $fresh->lang);
        self::assertSame('2026-01-02 03:04:05', $fresh->dtime->format('Y-m-d H:i:s'));
    }
}
