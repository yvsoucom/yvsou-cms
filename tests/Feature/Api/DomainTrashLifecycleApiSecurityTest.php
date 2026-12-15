<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainTrashLifecycleApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_trashed_domain_rejects_domain_updates_membership_management_and_grant_management(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $domain = $this->makeDomain($owner, 'trashed-domain.example', true);

        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => $domain->domainid,
            'checked' => 0,
            'rights' => false,
            'name4group' => 'Member',
        ]);
        DB::table('domain_grant_users')->insert([
            'domainid' => $domain->domainid,
            'userid' => $member->id,
        ]);

        $token = $this->token($owner);
        $this->withToken($token)
            ->getJson('/api/v1/domains/trashed-domain.example/membership')->assertNotFound();
        $this->withToken($token)
            ->postJson('/api/v1/domains/trashed-domain.example/membership')->assertNotFound();
        $this->withToken($token)
            ->getJson('/api/v1/domains/trashed-domain.example/members')->assertNotFound();
        $this->withToken($token)
            ->getJson('/api/v1/domains/trashed-domain.example/membership-requests')->assertNotFound();
        $this->withToken($token)
            ->patchJson('/api/v1/domains/trashed-domain.example/membership-requests/'.$member->id.'/approve')->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/trashed-domain.example/members/'.$member->id)->assertNotFound();

        $this->withToken($token)
            ->getJson('/api/v1/domains/trashed-domain.example/grants')->assertNotFound();
        $this->withToken($token)
            ->postJson('/api/v1/domains/trashed-domain.example/grants', [
                'type' => 'user',
                'user_id' => $member->id,
            ])->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/trashed-domain.example/grants/user/1')->assertNotFound();

        $this->withToken($token)
            ->patchJson('/api/v1/domains/trashed-domain.example', ['bHide' => true])->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/trashed-domain.example')->assertNotFound();

        $this->assertDatabaseHas('domain_names', [
            'domainid' => $domain->domainid,
            'userid' => $member->id,
            'checked' => 0,
        ]);
        $this->assertDatabaseHas('domain_grant_users', [
            'domainid' => $domain->domainid,
            'userid' => $member->id,
        ]);
    }

    public function test_api_delete_moves_only_the_selected_domain_to_trash(): void
    {
        $owner = User::factory()->create();
        $parent = $this->makeDomain($owner, 'api-parent-only');
        $child = $this->makeDomain($owner, 'api-parent-only.child');
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => 'child',
        ]);

        $this->withToken($this->token($owner))
            ->deleteJson('/api/v1/domains/'.$parent->domainid)
            ->assertOk();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => true,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => false,
        ]);
    }

    public function test_members_cannot_leave_a_trashed_domain_through_the_api(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $domain = $this->makeDomain($owner, 'trashed-leave.example', true);

        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => $domain->domainid,
            'checked' => 0,
            'rights' => false,
            'name4group' => 'Member',
        ]);

        $this->withToken($this->token($member))
            ->deleteJson('/api/v1/domains/'.$domain->domainid.'/membership')
            ->assertNotFound();

        $this->assertDatabaseHas('domain_names', [
            'userid' => $member->id,
            'domainid' => $domain->domainid,
            'checked' => 0,
        ]);
    }

    public function test_child_domain_under_trashed_parent_is_hidden_from_api_and_permission_routes(): void
    {
        $owner = User::factory()->create();
        $parent = $this->makeDomain($owner, 'trashed-parent');
        $child = $this->makeDomain($owner, 'trashed-parent.child');
        $parent->bTrash = true;
        $parent->save();

        DB::table('domain_tree_child_ids')->insert([
            'domainid' => 'trashed-parent',
            'child_id' => 'child',
        ]);

        $token = $this->token($owner);
        $this->withToken($token)
            ->getJson('/api/v1/domains/'.$child->domainid)
            ->assertNotFound();
        $this->withToken($token)
            ->getJson('/api/v1/domains/'.$child->domainid.'/grants')
            ->assertNotFound();
        $this->withToken($token)
            ->postJson('/api/v1/domains/'.$child->domainid.'/grants', [
                'type' => 'user',
                'user_id' => $owner->id,
            ])->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/'.$child->domainid.'/grants/user/1')
            ->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/'.$child->domainid)
            ->assertNotFound();

        $response = $this->withToken($token)->getJson('/api/v1/domains');
        $response->assertOk();
        self::assertFalse(collect($response->json('data.data'))->contains(
            fn (array $domain): bool => $domain['domainid'] === $child->domainid
        ));
    }

    public function test_group_grants_cannot_target_trashed_or_non_primary_domains(): void
    {
        $owner = User::factory()->create();
        $active = $this->makeDomain($owner, 'active-parent.example');
        $this->makeDomain($owner, 'trashed-target.example', true);

        $token = $this->token($owner);
        $this->withToken($token)
            ->postJson('/api/v1/domains/'.$active->domainid.'/grants', [
                'type' => 'group',
                'group_id' => 'trashed-target.example',
            ])->assertUnprocessable();

        $nonPrimary = DomainManager::query()->create([
            'domainid' => 'non-primary-target.example',
            'userid' => $owner->id,
            'm_type' => 'm',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/domains/'.$active->domainid.'/grants', [
                'type' => 'group',
                'group_id' => $nonPrimary->domainid,
            ])->assertUnprocessable();

        $this->assertDatabaseMissing('domain_grant_groups', [
            'domainid' => $active->domainid,
            'grant_domain' => 'trashed-target.example',
        ]);
        $this->assertDatabaseMissing('domain_grant_groups', [
            'domainid' => $active->domainid,
            'grant_domain' => 'non-primary-target.example',
        ]);
    }

    private function makeDomain(User $owner, string $domainId, bool $trashed = false): DomainManager
    {
        return DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => $trashed,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['domains.read', 'domains.write', 'domains.permissions', 'domains.members'],
            'domain-trash-lifecycle-test'
        );
    }
}
