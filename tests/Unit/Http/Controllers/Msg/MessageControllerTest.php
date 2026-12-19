<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Msg;

use App\Models\DomainMsgCast;
use App\Models\DomainMsgCenter;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MessageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_only_unread_global_broadcasts_for_the_current_language(): void
    {
        app()->setLocale('en');
        $visible = DomainMsgCast::query()->create([
            'msg_content' => 'Public maintenance notice',
            'msg_handled' => 0,
            'lang' => 30,
            'dtime' => now(),
        ]);
        DomainMsgCast::query()->create([
            'msg_content' => 'Already read notice',
            'msg_handled' => 1,
            'lang' => 30,
            'dtime' => now(),
        ]);
        DomainMsgCast::query()->create([
            'msg_content' => 'Different language notice',
            'msg_handled' => 0,
            'lang' => 1,
            'dtime' => now(),
        ]);

        $this->get(route('message.index'))
            ->assertOk()
            ->assertViewHas('allMessages', function (array $messages) use ($visible): bool {
                return count($messages) === 1 && $messages[0]->msgid === $visible->msgid;
            })
            ->assertViewHas('lastReadTime', null);
    }

    public function test_authenticated_user_sees_direct_and_active_group_messages_and_read_time_is_recorded(): void
    {
        app()->setLocale('en');
        $sender = User::factory()->create(['name' => 'Message sender']);
        $recipient = User::factory()->create(['name' => 'Message recipient']);

        DomainMsgCenter::query()->create([
            'msg_content' => 'Direct message',
            'from_userid' => $sender->id,
            'to_userid' => $recipient->id,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 30,
            'dtime' => now(),
        ]);
        DomainManager::query()->create([
            'domainid' => 'root.1',
            'userid' => $sender->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        DomainMsgCenter::query()->create([
            'msg_content' => 'Group message',
            'from_userid' => $sender->id,
            'to_userid' => 0,
            'msg_handled' => 0,
            'to_domainid' => 'root.1',
            'cast_type' => 1,
            'lang' => 30,
            'dtime' => now(),
        ]);
        DomainName::query()->create([
            'userid' => $recipient->id,
            'domainid' => 'root.1',
            'checked' => 0,
            'name4group' => 'Recipient',
        ]);

        $response = $this->actingAs($recipient)->get(route('message.index'));

        $response->assertOk()
            ->assertViewHas('allMessages', function (array $messages): bool {
                $contents = array_map(
                    static fn ($message): string => $message->msg_content,
                    $messages
                );

                return in_array('Direct message', $contents, true)
                    && in_array('Group message', $contents, true);
            })
            ->assertViewHas('lastReadTime', null);

        $this->assertDatabaseHas('domain_msg_reads', [
            'userid' => $recipient->id,
            'lang' => 30,
        ]);
    }
}
