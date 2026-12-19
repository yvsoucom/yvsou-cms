<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainName;
use App\Models\DomainManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MessageCenterControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
    }

    public function test_guest_sees_only_unhandled_global_broadcasts_in_the_active_language(): void
    {
        $visibleId = $this->globalMessage('Public notice', 30, 0);
        $this->globalMessage('Handled notice', 30, 1);
        $this->globalMessage('Other language notice', 1, 0);

        $sender = User::factory()->create();
        $this->directMessage($sender, User::factory()->create(), 'Private notice', 30);
        $this->groupMessage($sender, 'Group notice', 'root.100', 30);

        $this->get(route('message.index'))
            ->assertOk()
            ->assertViewHas('allMessages', function (array $messages) use ($visibleId): bool {
                return count($messages) === 1
                    && (int) $messages[0]->msgid === $visibleId
                    && $messages[0]->msg_content === 'Public notice';
            })
            ->assertViewHas('lastReadTime', null)
            ->assertDontSee('Private notice')
            ->assertDontSee('Group notice');
    }

    public function test_authenticated_user_sees_only_their_own_direct_messages_and_active_group_messages(): void
    {
        $recipient = User::factory()->create();
        $otherUser = User::factory()->create();
        $sender = User::factory()->create();

        $this->directMessage($sender, $recipient, 'Recipient direct message', 30);
        $this->directMessage($sender, $otherUser, 'Another user direct message', 30);
        DomainManager::query()->create([
            'domainid' => 'root.101',
            'userid' => $sender->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);
        $this->groupMessage($sender, 'Active member group message', 'root.101', 30);
        $this->groupMessage($sender, 'Pending member group message', 'root.102', 30);
        DB::table('domain_msg_centers')->insert([
            'msg_content' => 'Group message must not enter a direct inbox',
            'from_userid' => $sender->id,
            'to_userid' => $recipient->id,
            'msg_handled' => 0,
            'to_domainid' => 'root.999',
            'cast_type' => 1,
            'lang' => 30,
            'dtime' => now(),
        ]);

        DomainName::query()->create([
            'userid' => $recipient->id,
            'domainid' => 'root.101',
            'checked' => 0,
            'name4group' => 'Active recipient',
        ]);
        DomainName::query()->create([
            'userid' => $recipient->id,
            'domainid' => 'root.102',
            'checked' => 1,
            'name4group' => 'Pending recipient',
        ]);

        $this->actingAs($recipient)
            ->get(route('message.index'))
            ->assertOk()
            ->assertSee('Recipient direct message')
            ->assertSee('Active member group message')
            ->assertDontSee('Another user direct message')
            ->assertDontSee('Pending member group message')
            ->assertDontSee('Group message must not enter a direct inbox');
    }

    public function test_group_messages_are_not_visible_without_an_active_domain_membership(): void
    {
        $recipient = User::factory()->create();
        $sender = User::factory()->create();

        $this->groupMessage($sender, 'Must remain private', 'root.103', 30);

        $this->actingAs($recipient)
            ->get(route('message.index'))
            ->assertOk()
            ->assertDontSee('Must remain private');
    }

    public function test_authenticated_read_time_is_scoped_to_user_and_language_and_then_advanced(): void
    {
        $recipient = User::factory()->create();
        $oldReadTime = now()->subDay()->startOfSecond();

        DB::table('domain_msg_reads')->insert([
            'userid' => $recipient->id,
            'lang' => 30,
            'readtime' => $oldReadTime,
        ]);

        $this->actingAs($recipient)
            ->get(route('message.index'))
            ->assertOk()
            ->assertViewHas('lastReadTime', function ($readTime) use ($oldReadTime): bool {
                return $readTime !== null
                    && (string) $readTime === $oldReadTime->toDateTimeString();
            });

        $storedReadTime = DB::table('domain_msg_reads')
            ->where('userid', $recipient->id)
            ->where('lang', 30)
            ->value('readtime');

        self::assertNotNull($storedReadTime);
        self::assertGreaterThan(
            $oldReadTime->timestamp,
            strtotime((string) $storedReadTime)
        );
        $this->assertDatabaseMissing('domain_msg_reads', [
            'userid' => $recipient->id,
            'lang' => 1,
        ]);
    }

    public function test_message_body_is_html_escaped_in_the_rendered_message_center(): void
    {
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $payload = '<script>window.messageCenterPwned = true</script>';

        $this->directMessage($sender, $recipient, $payload, 30);

        $response = $this->actingAs($recipient)->get(route('message.index'));

        $response->assertOk()
            ->assertSee(e($payload), false)
            ->assertDontSee($payload, false);
    }

    private function globalMessage(string $content, int $language, int $handled): int
    {
        return (int) DB::table('domain_msg_casts')->insertGetId([
            'msg_content' => $content,
            'msg_handled' => $handled,
            'lang' => $language,
            'dtime' => now(),
        ], 'msgid');
    }

    private function directMessage(User $sender, User $recipient, string $content, int $language): void
    {
        DB::table('domain_msg_centers')->insert([
            'msg_content' => $content,
            'from_userid' => $sender->id,
            'to_userid' => $recipient->id,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => $language,
            'dtime' => now(),
        ]);
    }

    private function groupMessage(User $sender, string $content, string $domainId, int $language): void
    {
        DB::table('domain_msg_centers')->insert([
            'msg_content' => $content,
            'from_userid' => $sender->id,
            'to_userid' => 0,
            'msg_handled' => 0,
            'to_domainid' => $domainId,
            'cast_type' => 1,
            'lang' => $language,
            'dtime' => now(),
        ]);
    }

    public function test_group_broadcast_is_hidden_when_the_member_domain_is_trashed(): void
    {
        $recipient = User::factory()->create();
        $sender = User::factory()->create();

        DomainManager::query()->create([
            'domainid' => 'root.104',
            'userid' => $sender->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => true,
            'cDate' => now(),
        ]);
        DomainName::query()->create([
            'userid' => $recipient->id,
            'domainid' => 'root.104',
            'checked' => 0,
            'name4group' => 'Active-looking membership',
        ]);
        $this->groupMessage($sender, 'Trashed domain broadcast must be hidden', 'root.104', 30);

        $this->actingAs($recipient)
            ->get(route('message.index'))
            ->assertOk()
            ->assertDontSee('Trashed domain broadcast must be hidden');
    }

}
