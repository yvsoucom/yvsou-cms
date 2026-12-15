<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainMsgCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainMsgCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_center_persists_sender_recipient_and_delivery_state(): void
    {
        $message = DomainMsgCenter::query()->create([
            'msg_content' => '{"type":"comment.reply","data":{"id":7}}',
            'from_userid' => '10',
            'to_userid' => '20',
            'msg_handled' => '0',
            'to_domainid' => '',
            'cast_type' => '0',
            'lang' => '30',
            'dtime' => '2026-01-02 03:04:05',
        ]);

        $fresh = $message->fresh();

        self::assertSame($message->msgid, $fresh->msgid);
        self::assertIsInt($fresh->from_userid);
        self::assertIsInt($fresh->to_userid);
        self::assertIsInt($fresh->msg_handled);
        self::assertSame(10, $fresh->from_userid);
        self::assertSame(20, $fresh->to_userid);
        self::assertSame(0, $fresh->msg_handled);
        self::assertSame(0, $fresh->cast_type);
        self::assertSame(30, $fresh->lang);
    }
}
