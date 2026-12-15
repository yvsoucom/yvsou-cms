<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class UserPrivacyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_read_only_their_own_profile_and_secret_fields_are_never_serialized(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->token($user, ['users.read']);

        $this->withToken($token)
            ->getJson('/api/v1/users/'.$user->id)
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.two_factor_secret')
            ->assertJsonMissingPath('data.api_tokens');

        $this->withToken($token)
            ->getJson('/api/v1/users/'.$other->id)
            ->assertForbidden();
    }

    public function test_only_administrators_can_list_users_or_read_another_users_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create();
        $token = $this->token($admin, ['users.read']);

        $this->withToken($token)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonFragment(['id' => $other->id, 'email' => $other->email])
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.0.remember_token');

        $this->withToken($token)
            ->getJson('/api/v1/users/'.$other->id)
            ->assertOk()
            ->assertJsonPath('data.id', $other->id)
            ->assertJsonMissingPath('data.password');
    }

    public function test_non_admin_cannot_change_own_role_or_email_through_api_profile_update(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $token = $this->token($user, ['users.write']);

        $this->withToken($token)
            ->patchJson('/api/v1/users/'.$user->id, [
                'name' => 'Updated profile',
                'email' => 'attacker-controlled@example.test',
                'role' => 'admin',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.email', $user->email);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => 'user',
            'email' => $user->email,
            'name' => 'Updated profile',
        ]);
    }

    public function test_api_registration_rejects_invalid_credentials_and_ignores_privileged_role_input(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Invalid Email',
            'email' => 'not-an-email',
            'password' => 'Strong-Passw0rd!',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Short Password',
            'email' => 'short-api-password@example.test',
            'password' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Role Injection Attempt',
            'email' => 'role-injection@example.test',
            'password' => 'Strong-Passw0rd!',
            'role' => 'admin',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'user');

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.id'),
            'email' => 'role-injection@example.test',
            'role' => 'user',
        ]);
    }

    public function test_administrator_api_user_creation_does_not_accept_caller_selected_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $this->token($admin, ['users.write']);

        $response = $this->withToken($token)
            ->postJson('/api/v1/users', [
                'name' => 'Created Through API',
                'email' => 'api-created-user@example.test',
                'password' => 'Strong-Passw0rd!',
                'role' => 'admin',
            ])->assertCreated()
                ->assertJsonPath('data.role', 'user');

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.id'),
            'email' => 'api-created-user@example.test',
            'role' => 'user',
        ]);
    }

    public function test_current_user_endpoint_uses_the_same_allowlisted_profile_representation(): void
    {
        $user = User::factory()->create();
        $token = $this->token($user, []);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    private function token(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'user-privacy-test');
    }
}
