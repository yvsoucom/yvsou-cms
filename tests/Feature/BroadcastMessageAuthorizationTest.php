<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainManager;
use App\Models\DomainMsgCenter;
use App\Models\DomainMsgCast;
use App\Models\DomainName;
use App\Models\User;
use App\Services\LocaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BroadcastMessageAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
    }

    public function test_guest_cannot_open_or_submit_the_platform_broadcast_form(): void
    {
        $this->get(route('admin.castmsg.edit'))->assertRedirect(route('login'));
        $this->post(route('admin.castmsg.update'), ['message' => 'Unauthorized'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('domain_msg_casts', 0);
    }

    public function test_non_admin_cannot_open_or_submit_the_platform_broadcast_form(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('admin.castmsg.edit'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.castmsg.update'), ['message' => 'Unauthorized'])
            ->assertForbidden();

        $this->assertDatabaseCount('domain_msg_casts', 0);
    }

    public function test_admin_can_create_a_platform_broadcast_in_the_current_language(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $message = 'Platform maintenance notice';

        $this->actingAs($admin)
            ->get(route('admin.castmsg.edit'))
            ->assertOk()
            ->assertSee(route('admin.castmsg.update'), false);

        $this->post(route('admin.castmsg.update'), ['message' => $message])
            ->assertRedirect(route('home'))
            ->assertSessionHas('message');

        $this->assertDatabaseHas('domain_msg_casts', [
            'msg_content' => $message,
            'lang' => app(LocaleService::class)->getcurlang(),
            'msg_handled' => 0,
        ]);
    }

    public function test_platform_broadcast_rejects_non_string_empty_and_oversized_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.castmsg.edit'))
            ->post(route('admin.castmsg.update'), ['message' => ''])
            ->assertSessionHasErrors('message');

        $this->post(route('admin.castmsg.update'), ['message' => ['not', 'a', 'string']])
            ->assertSessionHasErrors('message');

        $this->post(route('admin.castmsg.update'), ['message' => str_repeat('x', 60001)])
            ->assertSessionHasErrors('message');

        $this->assertDatabaseCount('domain_msg_casts', 0);
    }

    public function test_group_owner_can_open_and_submit_a_group_broadcast(): void
    {
        [$owner, $groupId] = $this->ownedGroup();
        $message = 'Group-wide announcement';

        $this->actingAs($owner)
            ->get(route('group.groupmessage', ['groupid' => $groupId]))
            ->assertOk()
            ->assertSee(route('group.castmessagestore'), false);

        $this->post(route('group.castmessagestore'), [
            'groupid' => $groupId,
            'message' => $message,
        ])->assertRedirect(route('domainview.index', ['groupid' => $groupId]));

        $this->assertDatabaseHas('domain_msg_centers', [
            'to_domainid' => $groupId,
            'msg_content' => $message,
            'from_userid' => $owner->id,
            'to_userid' => 0,
            'cast_type' => 1,
            'lang' => app(LocaleService::class)->getcurlang(),
        ]);
    }

    public function test_non_owner_cannot_open_or_submit_group_broadcasts_or_member_messages(): void
    {
        [$owner, $groupId] = $this->ownedGroup();
        $otherUser = User::factory()->create(['role' => 'user']);
        $recipient = User::factory()->create();

        DomainName::query()->create([
            'userid' => $recipient->id,
            'domainid' => $groupId,
            'checked' => 0,
            'name4group' => 'Active recipient',
        ]);

        $this->actingAs($otherUser)
            ->get(route('group.groupmessage', ['groupid' => $groupId]))
            ->assertForbidden();

        $this->post(route('group.castmessagestore'), [
            'groupid' => $groupId,
            'message' => 'Unauthorized group broadcast',
        ])->assertForbidden();

        $this->post(route('group.messagestore'), [
            'groupid' => $groupId,
            'message' => 'Unauthorized direct message',
            'userids' => [$recipient->id],
        ])->assertForbidden();

        $this->assertDatabaseCount('domain_msg_centers', 0);
    }

    public function test_group_owner_can_send_direct_messages_to_multiple_active_members(): void
    {
        [$owner, $groupId] = $this->ownedGroup();
        $first = User::factory()->create();
        $second = User::factory()->create();

        foreach ([$first, $second] as $member) {
            DomainName::query()->create([
                'userid' => $member->id,
                'domainid' => $groupId,
                'checked' => 0,
                'name4group' => $member->name,
            ]);
        }

        $message = 'A message for active group members';

        $this->actingAs($owner)
            ->post(route('group.messagestore'), [
                'groupid' => $groupId,
                'message' => $message,
                'userids' => [$first->id, $second->id],
            ])
            ->assertRedirect(route('domainview.index', ['groupid' => $groupId]));

        $this->assertDatabaseCount('domain_msg_centers', 2);
        foreach ([$first, $second] as $member) {
            $this->assertDatabaseHas('domain_msg_centers', [
                'to_domainid' => $groupId,
                'msg_content' => $message,
                'from_userid' => $owner->id,
                'to_userid' => $member->id,
                'cast_type' => 0,
            ]);
        }
    }

    public function test_group_direct_message_batch_rejects_pending_blocked_and_foreign_recipients_without_partial_delivery(): void
    {
        [$owner, $groupId] = $this->ownedGroup();
        $active = User::factory()->create();
        $pending = User::factory()->create();
        $blocked = User::factory()->create();
        $foreign = User::factory()->create();

        foreach ([[$active, 0], [$pending, 2], [$blocked, 1]] as [$member, $status]) {
            DomainName::query()->create([
                'userid' => $member->id,
                'domainid' => $groupId,
                'checked' => $status,
                'name4group' => $member->name,
            ]);
        }
        DomainName::query()->create([
            'userid' => $foreign->id,
            'domainid' => 'another-group',
            'checked' => 0,
            'name4group' => $foreign->name,
        ]);

        foreach ([[$active->id, $pending->id], [$active->id, $blocked->id], [$active->id, $foreign->id]] as $recipientIds) {
            $this->actingAs($owner)
                ->from(route('group.sendMessage2Users', ['groupid' => $groupId]))
                ->post(route('group.messagestore'), [
                    'groupid' => $groupId,
                    'message' => 'Must not be partially delivered',
                    'userids' => $recipientIds,
                ])
                ->assertSessionHasErrors('userids');

            $this->assertDatabaseCount('domain_msg_centers', 0);
        }
    }

    public function test_group_recipient_selection_page_accepts_only_active_members_and_valid_arrays(): void
    {
        [$owner, $groupId] = $this->ownedGroup();
        $active = User::factory()->create();
        $pending = User::factory()->create();

        DomainName::query()->create([
            'userid' => $active->id,
            'domainid' => $groupId,
            'checked' => 0,
            'name4group' => $active->name,
        ]);
        DomainName::query()->create([
            'userid' => $pending->id,
            'domainid' => $groupId,
            'checked' => 2,
            'name4group' => $pending->name,
        ]);

        $this->actingAs($owner)
            ->get(route('group.editmessage', [
                'groupid' => $groupId,
                'selected_users' => [$active->id],
            ]))
            ->assertOk()
            ->assertSee(route('group.messagestore'), false);

        $this->get(route('group.editmessage', [
            'groupid' => $groupId,
            'selected_users' => [$pending->id],
        ]))->assertSessionHasErrors('selected_users');

        $this->get(route('group.editmessage', [
            'groupid' => $groupId,
            'selected_users' => 'not-an-array',
        ]))->assertSessionHasErrors('selected_users');
    }

    public function test_group_message_endpoints_reject_missing_groups_and_invalid_payloads(): void
    {
        [$owner] = $this->ownedGroup();

        $this->actingAs($owner)
            ->post(route('group.castmessagestore'), [
                'groupid' => 'missing-group',
                'message' => 'No such group',
            ])->assertNotFound();

        $this->post(route('group.messagestore'), [
            'groupid' => 'missing-group',
            'message' => 'No such group',
            'userids' => [999999],
        ])->assertNotFound();

        $this->assertDatabaseCount('domain_msg_centers', 0);
    }

    private function ownedGroup(): array
    {
        $owner = User::factory()->create(['role' => 'user']);
        $groupId = 'root.' . fake()->unique()->numberBetween(1000, 999999);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => $groupId,
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        return [$owner, $groupId];
    }
}
