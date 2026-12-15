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

}
