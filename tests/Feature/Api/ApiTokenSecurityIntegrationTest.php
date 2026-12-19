<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Services\ApiTokenService;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiTokenSecurityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_issues_one_primary_token_with_all_interactive_api_scopes(): void
    {
        $user = $this->makeUser();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'test-password',
        ])->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id);

        $plainToken = $response->json('data.access_token');
        $this->assertIsString($plainToken);
        $this->assertNotSame('', $plainToken);

        $token = ApiToken::query()
            ->where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertSame([
            'users.read',
            'users.write',
            'posts.read',
            'posts.write',
            'comments.read',
            'comments.write',
            'domains.read',
            'domains.write',
            'domains.permissions',
            'domains.members',
            'files.read',
            'files.write',
            'bookings.read',
            'bookings.write',
            'messages.read',
            'messages.write',
            'search.read',
            'settings.manage',
            'tokens.manage',
        ], $token->scopes);

        $this->assertSame(1, ApiToken::query()->where('user_id', $user->id)->count());

        $this->withToken($plainToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_secondary_token_cannot_delegate_token_management_scope(): void
    {
        $user = $this->makeUser();
        $primaryToken = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary'
        );

        $this->withHeader('Authorization', 'Bearer '.$primaryToken)
            ->postJson('/api/v1/tokens', [
                'name' => 'escalation-attempt',
                'scopes' => ['tokens.manage'],
            ])
            ->assertUnprocessable();
    }

    public function test_primary_token_can_create_a_limited_secondary_token(): void
    {
        $user = $this->makeUser();
        $primaryToken = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary'
        );

        $this->withHeader('Authorization', 'Bearer '.$primaryToken)
            ->postJson('/api/v1/tokens', [
                'name' => 'readonly-integration',
                'scopes' => ['posts.read', 'search.read'],
                'expires_in_days' => 30,
            ])
            ->assertCreated()
            ->assertJsonFragment([
                'name' => 'readonly-integration',
                'scopes' => ['posts.read', 'search.read'],
            ]);
    }

    public function test_read_only_message_scope_cannot_change_read_state(): void
    {
        $user = $this->makeUser();
        $readOnlyToken = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['messages.read'],
            'read-only'
        );

        $this->withHeader('Authorization', 'Bearer '.$readOnlyToken)
            ->patchJson('/api/v1/messages/1/read')
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$readOnlyToken)
            ->patchJson('/api/v1/notifications/1/read')
            ->assertForbidden();
    }

    public function test_expired_and_revoked_tokens_cannot_be_resolved_or_supply_scopes(): void
    {
        $user = $this->makeUser();
        $service = app(ApiTokenService::class);

        $expiredToken = $service->issue(
            $user,
            'user',
            ['posts.read'],
            'expired-token',
            -1
        );

        $this->assertNull($service->resolveUser($expiredToken));
        $this->assertSame([], $service->getScopes($expiredToken));

        $revokedToken = $service->issue(
            $user,
            'user',
            ['posts.read'],
            'revoked-token'
        );
        $service->revoke($revokedToken);

        $this->assertNull($service->resolveUser($revokedToken));
        $this->assertSame([], $service->getScopes($revokedToken));
    }

    public function test_token_creation_rejects_invalid_scopes_duplicates_and_expiry_bounds(): void
    {
        $user = $this->makeUser();
        $primaryToken = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary'
        );

        $invalidPayloads = [
            ['name' => 'unknown-scope', 'scopes' => ['admin.superuser']],
            ['name' => 'wildcard-scope', 'scopes' => ['*']],
            ['name' => 'duplicate-scope', 'scopes' => ['posts.read', 'posts.read']],
            ['name' => 'empty-scopes', 'scopes' => []],
            ['name' => 'zero-expiry', 'scopes' => ['posts.read'], 'expires_in_days' => 0],
            ['name' => 'long-expiry', 'scopes' => ['posts.read'], 'expires_in_days' => 366],
            ['name' => str_repeat('x', 101), 'scopes' => ['posts.read']],
        ];

        foreach ($invalidPayloads as $payload) {
            $this->withToken($primaryToken)
                ->postJson('/api/v1/tokens', $payload)
                ->assertUnprocessable();
        }

        $this->assertSame(1, ApiToken::query()->where('user_id', $user->id)->count());
    }

    public function test_token_creation_accepts_expiry_boundary_values(): void
    {
        $user = $this->makeUser();
        $primaryToken = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary'
        );

        foreach ([1, 365] as $days) {
            $this->withToken($primaryToken)
                ->postJson('/api/v1/tokens', [
                    'name' => 'expiry-'.$days,
                    'scopes' => ['posts.read'],
                    'expires_in_days' => $days,
                ])
                ->assertCreated()
                ->assertJsonPath('data.expires_in_days', $days);
        }

        $this->assertSame(3, ApiToken::query()->where('user_id', $user->id)->count());
    }

    public function test_token_listing_exposes_only_the_current_users_metadata_not_secrets(): void
    {
        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $service = app(ApiTokenService::class);

        $ownerToken = $service->issue($owner, 'user', ['users.read', 'tokens.manage'], 'owner-primary');
        $service->issue($owner, 'user', ['posts.read'], 'owner-secondary');
        $service->issue($otherUser, 'user', ['posts.write'], 'other-user-token');

        $response = $this->withToken($ownerToken)
            ->getJson('/api/v1/tokens')
            ->assertOk()
            ->assertJsonFragment(['name' => 'owner-primary'])
            ->assertJsonFragment(['name' => 'owner-secondary'])
            ->assertJsonMissing(['name' => 'other-user-token'])
            ->assertJsonMissingPath('data.0.token_hash')
            ->assertJsonMissingPath('data.0.access_token');

        $this->assertStringNotContainsString($ownerToken, $response->getContent());
    }

    public function test_primary_token_cannot_revoke_another_users_token(): void
    {
        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $service = app(ApiTokenService::class);

        $ownerToken = $service->issue($owner, 'user', ['users.read', 'tokens.manage'], 'owner-primary');
        $otherUsersToken = $service->issue($otherUser, 'user', ['posts.read'], 'other-user-token');
        $otherTokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $otherUsersToken))
            ->value('id');

        $this->withToken($ownerToken)
            ->deleteJson('/api/v1/tokens/'.$otherTokenId)
            ->assertNotFound();

        $this->assertDatabaseHas('api_tokens', [
            'id' => $otherTokenId,
            'user_id' => $otherUser->id,
            'is_revoked' => false,
        ]);
    }

    public function test_primary_token_can_revoke_its_own_secondary_token(): void
    {
        $user = $this->makeUser();
        $service = app(ApiTokenService::class);

        $primaryToken = $service->issue($user, 'user', ['users.read', 'tokens.manage'], 'primary');
        $secondaryToken = $service->issue($user, 'user', ['posts.read'], 'secondary');
        $secondaryTokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $secondaryToken))
            ->value('id');

        $this->withToken($primaryToken)
            ->deleteJson('/api/v1/tokens/'.$secondaryTokenId)
            ->assertOk()
            ->assertJsonPath('data.id', $secondaryTokenId);

        $this->assertDatabaseHas('api_tokens', [
            'id' => $secondaryTokenId,
            'user_id' => $user->id,
            'is_revoked' => true,
        ]);
        $this->assertSame([], $service->getScopes($secondaryToken));
        $this->assertNull($service->resolveUser($secondaryToken));

        // Retried revocation requests remain successful and cannot restore access.
        $this->withToken($primaryToken)
            ->deleteJson('/api/v1/tokens/'.$secondaryTokenId)
            ->assertOk()
            ->assertJsonPath('data.id', $secondaryTokenId);

        $this->assertDatabaseHas('api_tokens', [
            'id' => $secondaryTokenId,
            'is_revoked' => true,
        ]);
        $this->assertSame([], $service->getScopes($secondaryToken));
    }


    public function test_current_user_permissions_endpoint_returns_current_token_scopes(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['posts.read', 'domains.read'],
            'frontend-session'
        );

        $this->withToken($token)
            ->getJson('/api/v1/auth/permissions')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.api_scopes.0', 'posts.read')
            ->assertJsonPath('data.api_scopes.1', 'domains.read')
            ->assertJsonPath('data.domain', null);
    }

    public function test_current_user_permissions_endpoint_requires_a_valid_bearer_token(): void
    {
        $this->getJson('/api/v1/auth/permissions')->assertUnauthorized();

        $this->withToken('not-a-valid-token')
            ->getJson('/api/v1/auth/permissions')
            ->assertUnauthorized();
    }

    public function test_current_user_permissions_endpoint_rejects_invalid_domain_paths(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['domains.read'],
            'frontend-session'
        );

        $this->withToken($token)
            ->getJson('/api/v1/auth/permissions?domain_id=1.invalid')
            ->assertUnprocessable();
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'token-test-'.uniqid(),
            'alias_name' => 'token-test-alias-'.uniqid(),
            'email' => 'token-test-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
