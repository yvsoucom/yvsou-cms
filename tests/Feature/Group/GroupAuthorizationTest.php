<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Group;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use App\Services\ConstantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GroupAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function createDomain(User $owner, string $domainId = '10', bool $hidden = true): DomainManager
    {
        return DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => $hidden,
            'cDate' => now(),
        ]);
    }

    public function test_unrelated_authenticated_user_cannot_change_group_visibility(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->createDomain($owner);

        $this->actingAs($outsider)
            ->post(route('group.setpublic'), ['groupid' => '10'])
            ->assertForbidden();

        self::assertDatabaseHas('domain_managers', [
            'domainid' => '10',
            'bHide' => 1,
        ]);
    }

    public function test_group_owner_can_change_group_visibility(): void
    {
        $owner = User::factory()->create();
        $this->createDomain($owner);

        $this->actingAs($owner)
            ->post(route('group.setpublic'), ['groupid' => '10'])
            ->assertRedirect();

        self::assertDatabaseHas('domain_managers', [
            'domainid' => '10',
            'bHide' => 0,
        ]);
    }

    public function test_administrator_can_manage_another_users_group(): void
    {
        ConstantService::$adminHasAllRights = true;
        $owner = User::factory()->create();
        $administrator = User::factory()->create(['role' => 'admin']);
        $this->createDomain($owner);

        $this->actingAs($administrator)
            ->post(route('group.setpublic'), ['groupid' => '10'])
            ->assertRedirect();

        self::assertDatabaseHas('domain_managers', [
            'domainid' => '10',
            'bHide' => 0,
        ]);
    }

    public function test_public_group_member_can_join_and_leave(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $this->createDomain($owner, 'public-group', false);

        $this->actingAs($member)
            ->patch(route('group.joingroup', ['groupid' => 'public-group']))
            ->assertRedirect()
            ->assertSessionHas('message', 'You have joined the group.');

        $this->assertDatabaseHas('domain_names', [
            'domainid' => 'public-group',
            'userid' => $member->id,
            'checked' => 0,
        ]);

        $this->patch(route('group.quitgroup', ['groupid' => 'public-group']))
            ->assertRedirect()
            ->assertSessionHas('message', 'You have left the group.');

        $this->assertDatabaseMissing('domain_names', [
            'domainid' => 'public-group',
            'userid' => $member->id,
        ]);
    }

    public function test_private_group_join_creates_one_pending_request_and_rejects_repeat_join(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $this->createDomain($owner, 'private-group', true);

        $this->actingAs($member)
            ->patch(route('group.joingroup', ['groupid' => 'private-group']))
            ->assertRedirect()
            ->assertSessionHas('message', 'Your request to join the group has been submitted.');

        $this->patch(route('group.joingroup', ['groupid' => 'private-group']))
            ->assertRedirect()
            ->assertSessionHasErrors('group');

        $this->assertDatabaseCount('domain_names', 1);
        $this->assertDatabaseHas('domain_names', [
            'domainid' => 'private-group',
            'userid' => $member->id,
            'checked' => 2,
        ]);
    }

    public function test_blocked_member_cannot_create_another_join_request(): void
    {
        $owner = User::factory()->create();
        $blocked = User::factory()->create();
        $this->createDomain($owner, 'blocked-group', false);
        DomainName::query()->create([
            'domainid' => 'blocked-group',
            'userid' => $blocked->id,
            'checked' => 1,
            'name4group' => 'Blocked',
        ]);

        $this->actingAs($blocked)
            ->patch(route('group.joingroup', ['groupid' => 'blocked-group']))
            ->assertRedirect()
            ->assertSessionHasErrors('group');

        $this->assertDatabaseCount('domain_names', 1);
        $this->assertDatabaseHas('domain_names', [
            'domainid' => 'blocked-group',
            'userid' => $blocked->id,
            'checked' => 1,
        ]);
    }

    public function test_joining_an_unknown_group_does_not_create_a_membership(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)
            ->patch(route('group.joingroup', ['groupid' => 'missing-group']))
            ->assertRedirect()
            ->assertSessionHasErrors('group');

        $this->assertDatabaseCount('domain_names', 0);
    }

    public function test_group_approval_does_not_unblock_a_blocked_member(): void
    {
        $owner = User::factory()->create();
        $blocked = User::factory()->create();
        $pending = User::factory()->create();
        $this->createDomain($owner);

        DomainName::query()->create([
            'domainid' => '10',
            'userid' => $blocked->id,
            'checked' => 1,
            'name4group' => 'Blocked',
        ]);
        DomainName::query()->create([
            'domainid' => '10',
            'userid' => $pending->id,
            'checked' => 2,
            'name4group' => 'Pending',
        ]);

        $this->actingAs($owner)
            ->post(route('group.storeapprove'), [
                'groupid' => '10',
                'selected_users' => [$blocked->id, $pending->id],
            ])
            ->assertRedirect();

        self::assertDatabaseHas('domain_names', [
            'domainid' => '10',
            'userid' => $blocked->id,
            'checked' => 1,
        ]);
        self::assertDatabaseHas('domain_names', [
            'domainid' => '10',
            'userid' => $pending->id,
            'checked' => 0,
        ]);
    }
    public function test_member_cannot_clear_an_owner_imposed_block_by_leaving(): void
    {
        $owner = User::factory()->create();
        $blocked = User::factory()->create();
        $this->createDomain($owner);

        DomainName::query()->create([
            'domainid' => '10',
            'userid' => $blocked->id,
            'checked' => 1,
            'name4group' => 'Blocked',
        ]);

        $this->actingAs($blocked)
            ->patch(route('group.quitgroup', ['groupid' => '10']))
            ->assertSessionHasErrors('group');

        self::assertDatabaseHas('domain_names', [
            'domainid' => '10',
            'userid' => $blocked->id,
            'checked' => 1,
        ]);
    }

    public function test_group_approval_rejects_a_non_array_selection(): void
    {
        $owner = User::factory()->create();
        $this->createDomain($owner, 'approval-group');

        $this->actingAs($owner)
            ->post(route('group.storeapprove'), [
                'groupid' => 'approval-group',
                'selected_users' => 'not-an-array',
            ])
            ->assertSessionHasErrors('selected_users');
    }

    public function test_group_approval_rejects_duplicate_and_unknown_user_ids(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $this->createDomain($owner, 'approval-group');
        DomainName::query()->create([
            'domainid' => 'approval-group',
            'userid' => $member->id,
            'checked' => 2,
            'name4group' => 'Pending',
        ]);

        $this->actingAs($owner)
            ->post(route('group.storeapprove'), [
                'groupid' => 'approval-group',
                'selected_users' => [$member->id, $member->id],
            ])
            ->assertSessionHasErrors('selected_users.1');

        $this->post(route('group.storeapprove'), [
            'groupid' => 'approval-group',
            'selected_users' => [999999999],
        ])->assertSessionHasErrors('selected_users.0');

        self::assertDatabaseHas('domain_names', [
            'domainid' => 'approval-group',
            'userid' => $member->id,
            'checked' => 2,
        ]);
    }

    public function test_group_approval_accepts_a_batch_of_pending_members(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->createDomain($owner, 'approval-group');

        foreach ([$first, $second] as $member) {
            DomainName::query()->create([
                'domainid' => 'approval-group',
                'userid' => $member->id,
                'checked' => 2,
                'name4group' => $member->name,
            ]);
        }

        $this->actingAs($owner)
            ->post(route('group.storeapprove'), [
                'groupid' => 'approval-group',
                'selected_users' => [$first->id, $second->id],
            ])
            ->assertRedirect(route('domainview.index', 'approval-group'));

        foreach ([$first, $second] as $member) {
            self::assertDatabaseHas('domain_names', [
                'domainid' => 'approval-group',
                'userid' => $member->id,
                'checked' => 0,
            ]);
        }
    }

    public function test_non_manager_cannot_open_group_management_pages_or_submit_group_actions(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->createDomain($owner, '10');

        $this->actingAs($outsider)
            ->get(route('group.approvegroup', ['groupid' => '10']))
            ->assertForbidden();

        $this->get(route('group.groupmessage', ['groupid' => '10']))
            ->assertForbidden();

        $this->get(route('group.sendMessage2Users', ['groupid' => '10']))
            ->assertForbidden();

        $this->get(route('group.editmessage', [
            'groupid' => '10',
            'selected_users' => [$owner->id],
        ]))->assertForbidden();

        $this->post(route('group.storeapprove'), [
            'groupid' => '10',
            'selected_users' => [$owner->id],
        ])->assertForbidden();

        $this->post(route('group.castmessagestore'), [
            'groupid' => '10',
            'message' => 'Unauthorized broadcast',
        ])->assertForbidden();

        $this->post(route('group.messagestore'), [
            'groupid' => '10',
            'message' => 'Unauthorized direct message',
            'userids' => [$owner->id],
        ])->assertForbidden();
    }

    public function test_join_status_reports_none_pending_active_and_blocked_memberships(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $this->createDomain($owner, 'status-group');

        $this->actingAs($member);
        self::assertSame(-1, DomainName::getJoinStatus('status-group'));

        $membership = DomainName::query()->create([
            'domainid' => 'status-group',
            'userid' => $member->id,
            'checked' => 2,
            'name4group' => $member->name,
        ]);
        self::assertSame(2, DomainName::getJoinStatus('status-group'));

        $membership->update(['checked' => 0]);
        self::assertSame(0, DomainName::getJoinStatus('status-group'));

        $membership->update(['checked' => 1]);
        self::assertSame(1, DomainName::getJoinStatus('status-group'));
    }

}
