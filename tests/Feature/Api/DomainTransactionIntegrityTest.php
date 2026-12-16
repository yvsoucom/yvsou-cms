<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainGrantUser;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class DomainTransactionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_membership_join_is_idempotent_and_preserves_single_membership(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);
        $this->createDomain('501', $owner, false);
        $token = $this->issueToken($member, ['domains.members']);

        $this->withToken($token)
            ->postJson('/api/v1/domains/501/membership')
            ->assertCreated()
            ->assertJsonPath('data.state', 'member');

        $this->withToken($token)
            ->postJson('/api/v1/domains/501/membership')
            ->assertOk()
            ->assertJsonPath('data.state', 'member');

        $this->assertSame(1, DomainName::query()
            ->where('domainid', '501')
            ->where('userid', $member->id)
            ->count());
    }

    public function test_repeated_private_domain_join_keeps_one_pending_request(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);
        $this->createDomain('502', $owner, true);
        $token = $this->issueToken($member, ['domains.members']);

        $this->withToken($token)
            ->postJson('/api/v1/domains/502/membership')
            ->assertStatus(202)
            ->assertJsonPath('data.state', 'pending');

        $this->withToken($token)
            ->postJson('/api/v1/domains/502/membership')
            ->assertOk()
            ->assertJsonPath('data.state', 'pending');

        $this->assertSame(1, DomainName::query()
            ->where('domainid', '502')
            ->where('userid', $member->id)
            ->where('checked', 2)
            ->count());
    }

    public function test_repeated_user_grant_creation_is_idempotent(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $grantee = User::factory()->create(['role' => 'user']);
        $this->createDomain('503', $owner, true);
        $token = $this->issueToken($owner, ['domains.permissions']);

        foreach ([1, 2] as $_) {
            $this->withToken($token)
                ->postJson('/api/v1/domains/503/grants', [
                    'type' => 'user',
                    'user_id' => $grantee->id,
                ])
                ->assertCreated();
        }

        $this->assertSame(1, DomainGrantUser::query()
            ->where('domainid', '503')
            ->where('userid', $grantee->id)
            ->count());
    }

    public function test_failed_grant_insert_rolls_back_the_transaction(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $grantee = User::factory()->create(['role' => 'user']);
        $this->createDomain('504', $owner, true);
        $token = $this->issueToken($owner, ['domains.permissions']);

        DB::listen(static function ($event): void {
            $sql = strtolower(ltrim($event->sql));
            if (str_starts_with($sql, 'insert') && str_contains($sql, 'domain_grant_users')) {
                throw new RuntimeException('Simulated grant persistence failure');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->withToken($token)->postJson('/api/v1/domains/504/grants', [
                'type' => 'user',
                'user_id' => $grantee->id,
            ]);
            $this->fail('The simulated persistence failure should escape the request.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated grant persistence failure', $exception->getMessage());
        }

        $this->assertDatabaseMissing('domain_grant_users', [
            'domainid' => '504',
            'userid' => $grantee->id,
        ]);
    }

    private function createDomain(string $domainId, User $owner, bool $hidden): DomainManager
    {
        return DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => $hidden,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    private function issueToken(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue(
            $user,
            'user',
            $scopes,
            'transaction-integrity-test'
        );
    }
}
