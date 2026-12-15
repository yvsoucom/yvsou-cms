<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Group;

use App\Models\DomainManager;
use App\Models\DomainMsgCenter;
use App\Models\DomainName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GroupMessageSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_direct_messages_can_only_target_active_members_of_that_group(): void
    {
        $owner = User::factory()->create();
        $activeMember = User::factory()->create();
        $blockedMember = User::factory()->create();
        $pendingMember = User::factory()->create();
        $outsider = User::factory()->create();
        $this->createGroup($owner);

        $this->createMembership($activeMember, 0);
        $this->createMembership($blockedMember, 1);
        $this->createMembership($pendingMember, 2);

        $response = $this->actingAs($owner)
            ->from('/group/sendMessage2Users?groupid=group-message-1')
            ->post(route('group.messagestore'), [
                'groupid' => 'group-message-1',
                'message' => 'Group-only message',
                'userids' => [$activeMember->id, $blockedMember->id, $pendingMember->id, $outsider->id],
            ]);

        $response->assertRedirect('/group/sendMessage2Users?groupid=group-message-1');
        $response->assertSessionHasErrors('userids');
        $this->assertDatabaseCount('domain_msg_centers', 0);
    }

    public function test_group_direct_messages_are_delivered_to_selected_active_members(): void
    {
        $owner = User::factory()->create();
        $firstMember = User::factory()->create();
        $secondMember = User::factory()->create();
        $this->createGroup($owner);
        $this->createMembership($firstMember, 0);
        $this->createMembership($secondMember, 0);

        $this->actingAs($owner)
            ->post(route('group.messagestore'), [
                'groupid' => 'group-message-1',
                'message' => 'Members only',
                'userids' => [$firstMember->id, $secondMember->id],
            ])
            ->assertRedirect(route('domainview.index', ['groupid' => 'group-message-1']));

        $this->assertDatabaseCount('domain_msg_centers', 2);
        $this->assertDatabaseHas('domain_msg_centers', [
            'from_userid' => $owner->id,
            'to_userid' => $firstMember->id,
            'to_domainid' => 'group-message-1',
            'cast_type' => 0,
            'msg_content' => 'Members only',
        ]);
        $this->assertDatabaseHas('domain_msg_centers', [
            'from_userid' => $owner->id,
            'to_userid' => $secondMember->id,
            'to_domainid' => 'group-message-1',
            'cast_type' => 0,
            'msg_content' => 'Members only',
        ]);
    }

    public function test_group_message_payload_rejects_invalid_recipient_lists_and_oversized_content(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $this->createGroup($owner);
        $this->createMembership($member, 0);

        $this->actingAs($owner)
            ->from('/group/sendMessage2Users?groupid=group-message-1')
            ->post(route('group.messagestore'), [
                'groupid' => 'group-message-1',
                'message' => 'Invalid duplicate recipients',
                'userids' => [$member->id, $member->id],
            ])
            ->assertSessionHasErrors('userids.1');

        $this->actingAs($owner)
            ->from('/group/sendMessage2Users?groupid=group-message-1')
            ->post(route('group.messagestore'), [
                'groupid' => 'group-message-1',
                'message' => str_repeat('x', 60001),
                'userids' => [$member->id],
            ])
            ->assertSessionHasErrors('message');

        $this->assertDatabaseCount('domain_msg_centers', 0);
    }

    public function test_group_broadcast_submissions_are_rate_limited_per_authenticated_manager(): void
    {
        $owner = User::factory()->create();
        $this->createGroup($owner);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($owner)->post(route('group.castmessagestore'), [
                'groupid' => 'group-message-1',
                'message' => 'Broadcast '.$i,
            ])->assertRedirect();
        }

        $this->actingAs($owner)
            ->post(route('group.castmessagestore'), [
                'groupid' => 'group-message-1',
                'message' => 'Excess broadcast',
            ])
            ->assertTooManyRequests();

        $this->assertDatabaseCount('domain_msg_centers', 10);
    }

    private function createGroup(User $owner): void
    {
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'group-message-1',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);
    }

    private function createMembership(User $user, int $status): void
    {
        DomainName::query()->create([
            'domainid' => 'group-message-1',
            'userid' => $user->id,
            'checked' => $status,
            'name4group' => $user->name,
        ]);
    }
}
