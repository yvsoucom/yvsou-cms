<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\DomainName;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\User\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class UserDeletionTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_deletion_removes_credentials_and_access_relationships(): void
    {
        $user = $this->makeUser('delete-success');
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['posts.read'],
            'delete-success-token'
        );
        $tokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->value('id');

        $this->createAccessRelationships($user);

        app(UserService::class)->delete($user);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        // The user foreign-key cascade removes credential rows after the
        // service explicitly revokes them inside the same transaction.
        $this->assertDatabaseMissing('api_tokens', ['id' => $tokenId]);
        $this->assertDatabaseMissing('domain_names', ['userid' => $user->id]);
        $this->assertDatabaseMissing('domain_grant_users', ['userid' => $user->id]);
        $this->assertNull(app(ApiTokenService::class)->resolveUser($token));
    }

    public function test_user_deletion_failure_rolls_back_user_relationships_and_token_revocation(): void
    {
        $user = $this->makeUser('delete-rollback');
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['posts.read'],
            'delete-rollback-token'
        );
        $tokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->value('id');

        $this->createAccessRelationships($user);

        DB::listen(static function ($event): void {
            $sql = strtolower(ltrim($event->sql));
            if (str_starts_with($sql, 'delete') && str_contains($sql, 'users')) {
                throw new RuntimeException('Simulated user deletion failure');
            }
        });

        try {
            app(UserService::class)->delete($user);
            $this->fail('The simulated user deletion failure should escape the service.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated user deletion failure', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('api_tokens', [
            'id' => $tokenId,
            'is_revoked' => false,
        ]);
        $this->assertDatabaseHas('domain_names', [
            'domainid' => 'rollback-membership.example',
            'userid' => $user->id,
        ]);
        $this->assertDatabaseHas('domain_grant_users', [
            'domainid' => 'rollback-grant.example',
            'userid' => $user->id,
        ]);
        $this->assertNotNull(app(ApiTokenService::class)->resolveUser($token));
    }

    private function makeUser(string $suffix): User
    {
        return User::factory()->create([
            'name' => 'transaction-'.$suffix,
            'role' => 'user',
        ]);
    }

    private function createAccessRelationships(User $user): void
    {
        DomainName::query()->create([
            'domainid' => 'rollback-membership.example',
            'userid' => $user->id,
            'checked' => 0,
            'rights' => false,
            'name4group' => $user->name,
        ]);

        DB::table('domain_grant_users')->insert([
            'domainid' => 'rollback-grant.example',
            'userid' => $user->id,
        ]);
    }
}
