<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\DomainMsgCenter;
use App\Services\MessageService;
use App\WebSocket\WsEventBus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

final class MessageServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new ReflectionProperty(WsEventBus::class, 'listeners'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(WsEventBus::class, 'listeners'))->setValue(null, []);
        parent::tearDown();
    }

    public function test_send_persists_a_message_when_no_realtime_listener_is_available(): void
    {
        app()->setLocale('en');

        MessageService::send(10, 20, 'comment.reply', ['comment_id' => 55]);

        $message = DomainMsgCenter::query()->firstOrFail();

        self::assertSame(10, $message->from_userid);
        self::assertSame(20, $message->to_userid);
        self::assertSame(0, $message->msg_handled);
        self::assertSame(30, $message->lang);
        self::assertSame([
            'type' => 'comment.reply',
            'data' => ['comment_id' => 55],
        ], json_decode($message->msg_content, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_fetch_unread_returns_only_unread_messages_for_the_requested_user(): void
    {
        $unread = DomainMsgCenter::query()->create([
            'msg_content' => '{"type":"notice"}',
            'from_userid' => 10,
            'to_userid' => 20,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 30,
            'dtime' => now()->subMinute(),
        ]);
        DomainMsgCenter::query()->create([
            'msg_content' => '{"type":"read"}',
            'from_userid' => 10,
            'to_userid' => 20,
            'msg_handled' => 1,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 30,
            'dtime' => now(),
        ]);
        DomainMsgCenter::query()->create([
            'msg_content' => '{"type":"other-user"}',
            'from_userid' => 10,
            'to_userid' => 21,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 30,
            'dtime' => now(),
        ]);

        $messages = MessageService::fetchUnread(20);

        self::assertCount(1, $messages);
        self::assertSame($unread->msgid, $messages->first()->msgid);
    }

    public function test_mark_as_read_updates_the_handled_flag_for_the_selected_message(): void
    {
        $message = DomainMsgCenter::query()->create([
            'msg_content' => '{"type":"notice"}',
            'from_userid' => 10,
            'to_userid' => 20,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 30,
            'dtime' => now(),
        ]);

        MessageService::markAsRead($message->msgid);

        self::assertSame(1, $message->fresh()->msg_handled);
    }
}
