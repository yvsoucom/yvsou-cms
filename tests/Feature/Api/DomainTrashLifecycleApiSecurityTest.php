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

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.pro' => true]);
    }

    public function test_domain_trash_endpoints_require_the_pro_entitlement(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, '600');

        config(['app.pro' => false]);
        $token = $this->token($owner);

        $this->withToken($token)
            ->deleteJson('/api/v1/domains/'.$domain->domainid)
            ->assertForbidden();
        $this->withToken($token)
            ->getJson('/api/v1/domains/trash')
            ->assertForbidden();
        $this->withToken($token)
            ->postJson('/api/v1/domains/'.$domain->domainid.'/restore')
            ->assertForbidden();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/'.$domain->domainid.'/permanent')
            ->assertForbidden();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $domain->domainid,
            'bTrash' => false,
        ]);
    }

    public function test_trashed_domain_rejects_domain_updates_membership_management_and_grant_management(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $domain = $this->makeDomain($owner, '601', true);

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
            ->getJson('/api/v1/domains/601/membership')->assertNotFound();
        $this->withToken($token)
            ->postJson('/api/v1/domains/601/membership')->assertNotFound();
        $this->withToken($token)
            ->getJson('/api/v1/domains/601/members')->assertNotFound();
        $this->withToken($token)
            ->getJson('/api/v1/domains/601/membership-requests')->assertNotFound();
        $this->withToken($token)
            ->patchJson('/api/v1/domains/601/membership-requests/'.$member->id.'/approve')->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/601/members/'.$member->id)->assertNotFound();

        $this->withToken($token)
            ->getJson('/api/v1/domains/601/grants')->assertNotFound();
        $this->withToken($token)
            ->postJson('/api/v1/domains/601/grants', [
                'type' => 'user',
                'user_id' => $member->id,
            ])->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/601/grants/user/1')->assertNotFound();

        $this->withToken($token)
            ->patchJson('/api/v1/domains/601', ['bHide' => true])->assertNotFound();
        $this->withToken($token)
            ->deleteJson('/api/v1/domains/601')->assertStatus(409);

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
        $parent = $this->makeDomain($owner, '601');
        $child = $this->makeDomain($owner, '601.602');
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => '602',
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
        $domain = $this->makeDomain($owner, '603', true);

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
        $parent = $this->makeDomain($owner, '604');
        $child = $this->makeDomain($owner, '604.605');
        $parent->bTrash = true;
        $parent->save();

        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '604',
            'child_id' => '605',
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
            ->assertOk();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => true,
        ]);

        $response = $this->withToken($token)->getJson('/api/v1/domains');
        $response->assertOk();
        self::assertFalse(collect($response->json('data.data'))->contains(
            fn (array $domain): bool => $domain['domainid'] === $child->domainid
        ));
    }

    public function test_group_grants_cannot_target_trashed_or_non_primary_domains(): void
    {
        $owner = User::factory()->create();
        $active = $this->makeDomain($owner, '606');
        $this->makeDomain($owner, '607', true);

        $token = $this->token($owner);
        $this->withToken($token)
            ->postJson('/api/v1/domains/'.$active->domainid.'/grants', [
                'type' => 'group',
                'group_id' => '607',
            ])->assertUnprocessable();

        $nonPrimary = DomainManager::query()->create([
            'domainid' => '608',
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
            'grant_domain' => '607',
        ]);
        $this->assertDatabaseMissing('domain_grant_groups', [
            'domainid' => $active->domainid,
            'grant_domain' => '608',
        ]);
    }

    public function test_trash_index_only_lists_the_callers_trashed_domains_unless_admin(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownTrashed = $this->makeDomain($owner, '611', true);
        $this->makeDomain($other, '612', true);

        $response = $this->withToken($this->token($owner))
            ->getJson('/api/v1/domains/trash')
            ->assertOk();

        self::assertSame(
            [$ownTrashed->domainid],
            collect($response->json('data'))->pluck('domainid')->all()
        );

        $admin = User::factory()->create(['role' => 'admin']);
        $adminResponse = $this->withToken($this->token($admin))
            ->getJson('/api/v1/domains/trash')
            ->assertOk();

        self::assertEqualsCanonicalizing(
            ['611', '612'],
            collect($adminResponse->json('data'))->pluck('domainid')->all()
        );
    }

    public function test_api_restore_changes_only_the_selected_domain_and_requires_owner_or_admin(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $parent = $this->makeDomain($owner, '613', true);
        $child = $this->makeDomain($owner, '613.614', true);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => 614,
        ]);

        $this->withToken($this->token($other))
            ->postJson('/api/v1/domains/'.$parent->domainid.'/restore')
            ->assertForbidden();

        $this->withToken($this->token($owner))
            ->postJson('/api/v1/domains/'.$parent->domainid.'/restore')
            ->assertOk();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => false,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => true,
        ]);
    }

    public function test_api_permanent_delete_requires_every_descendant_to_be_trashed(): void
    {
        $owner = User::factory()->create();
        $parent = $this->makeDomain($owner, '615', true);
        $child = $this->makeDomain($owner, '615.616', false);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => 616,
        ]);

        $this->withToken($this->token($owner))
            ->deleteJson('/api/v1/domains/'.$parent->domainid.'/permanent')
            ->assertStatus(409);

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => true,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => false,
        ]);
    }

    public function test_api_permanent_delete_removes_only_an_owned_fully_trashed_subtree(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $parent = $this->makeDomain($owner, '617', true);
        $child = $this->makeDomain($owner, '617.618', true);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => 618,
        ]);

        $this->withToken($this->token($other))
            ->deleteJson('/api/v1/domains/'.$parent->domainid.'/permanent')
            ->assertForbidden();

        $this->withToken($this->token($owner))
            ->deleteJson('/api/v1/domains/'.$parent->domainid.'/permanent')
            ->assertOk();

        $this->assertDatabaseMissing('domain_managers', ['domainid' => $parent->domainid]);
        $this->assertDatabaseMissing('domain_managers', ['domainid' => $child->domainid]);
    }

    public function test_api_permanent_delete_rejects_a_missing_descendant_without_partial_deletion(): void
    {
        $owner = User::factory()->create();
        $parent = $this->makeDomain($owner, '619', true);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => $parent->domainid,
            'child_id' => 620,
        ]);

        $this->withToken($this->token($owner))
            ->deleteJson('/api/v1/domains/'.$parent->domainid.'/permanent')
            ->assertStatus(409);

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => true,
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
