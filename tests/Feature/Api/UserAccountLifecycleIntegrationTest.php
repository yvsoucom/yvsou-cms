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

final class UserAccountLifecycleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_deletion_revokes_tokens_and_removes_membership_and_direct_grants(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create();
        $domainOwner = User::factory()->create();

        DomainManager::query()->create([
            'userid' => $domainOwner->id,
            'domainid' => 'lifecycle-domain.example',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
        DomainName::query()->create([
            'userid' => $target->id,
            'domainid' => 'lifecycle-domain.example',
            'checked' => 0,
            'rights' => false,
            'name4group' => $target->name,
        ]);
        DB::table('domain_grant_users')->insert([
            'domainid' => 'lifecycle-domain.example',
            'userid' => $target->id,
        ]);

        $targetToken = app(ApiTokenService::class)->issue(
            $target,
            'user',
            ['users.read'],
            'to-be-deleted'
        );
        $adminToken = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['users.write'],
            'admin-delete'
        );

        $this->withToken($adminToken)
            ->deleteJson('/api/v1/users/'.$target->id)
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseMissing('api_tokens', ['user_id' => $target->id]);
        $this->assertDatabaseMissing('domain_names', ['userid' => $target->id]);
        $this->assertDatabaseMissing('domain_grant_users', ['userid' => $target->id]);

        $this->withToken($targetToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_account_with_domain_ownership_cannot_be_deleted_until_ownership_is_transferred(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $domain = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'owned-lifecycle-domain.example',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
        $adminToken = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['users.write'],
            'admin-delete-owner'
        );

        $this->withToken($adminToken)
            ->deleteJson('/api/v1/users/'.$owner->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Transfer or remove domain ownership before deleting this account');

        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertDatabaseHas('domain_managers', [
            'id' => $domain->id,
            'userid' => $owner->id,
        ]);
    }

    public function test_last_administrator_cannot_demote_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['users.write'],
            'last-admin'
        );

        $this->withToken($token)
            ->patchJson('/api/v1/users/'.$admin->id, ['role' => 'user'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'The last administrator cannot be demoted');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => 'admin',
        ]);
    }
}
