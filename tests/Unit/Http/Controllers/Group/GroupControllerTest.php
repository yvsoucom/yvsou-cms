<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Group;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GroupControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_joining_a_public_group_creates_an_active_membership(): void
    {
        $user = User::factory()->create(['alias_name' => 'Public member']);
        DomainManager::query()->create([
            'domainid' => 'root.public',
            'userid' => 10,
            'm_type' => 'c',
            'bHide' => false,
            'cDate' => now(),
        ]);

        $this->actingAs($user)
            ->patch(route('group.joingroup', ['groupid' => 'root.public']))
            ->assertRedirect();

        $this->assertDatabaseHas('domain_names', [
            'userid' => $user->id,
            'domainid' => 'root.public',
            'checked' => 0,
            'name4group' => 'Public member',
        ]);
    }

    public function test_joining_a_private_group_creates_a_pending_membership(): void
    {
        $user = User::factory()->create(['alias_name' => 'Private applicant']);
        DomainManager::query()->create([
            'domainid' => 'root.private',
            'userid' => 10,
            'm_type' => 'c',
            'bHide' => true,
            'cDate' => now(),
        ]);

        $this->actingAs($user)
            ->patch(route('group.joingroup', ['groupid' => 'root.private']))
            ->assertRedirect();

        $this->assertDatabaseHas('domain_names', [
            'userid' => $user->id,
            'domainid' => 'root.private',
            'checked' => 2,
        ]);
    }

    public function test_quitting_a_group_removes_only_the_current_users_membership(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        DomainManager::query()->create([
            'domainid' => 'root.1',
            'userid' => $otherUser->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        DomainName::query()->create([
            'userid' => $user->id,
            'domainid' => 'root.1',
            'checked' => 0,
            'name4group' => 'Current user',
        ]);
        DomainName::query()->create([
            'userid' => $otherUser->id,
            'domainid' => 'root.1',
            'checked' => 0,
            'name4group' => 'Other user',
        ]);

        $this->actingAs($user)
            ->patch(route('group.quitgroup', ['groupid' => 'root.1']))
            ->assertRedirect();

        $this->assertDatabaseMissing('domain_names', [
            'userid' => $user->id,
            'domainid' => 'root.1',
        ]);
        $this->assertDatabaseHas('domain_names', [
            'userid' => $otherUser->id,
            'domainid' => 'root.1',
        ]);
    }
}
