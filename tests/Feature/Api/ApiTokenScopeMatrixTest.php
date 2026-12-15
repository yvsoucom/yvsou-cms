<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ApiTokenScopeMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_without_required_scope_is_denied_across_api_route_groups(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read'],
            'scope-matrix'
        );

        $cases = [
            ['GET', '/api/v1/tokens', 'tokens.manage'],
            ['POST', '/api/v1/posts', 'posts.write'],
            ['GET', '/api/v1/posts', 'posts.read'],
            ['POST', '/api/v1/comments', 'comments.write'],
            ['POST', '/api/v1/domains', 'domains.write'],
            ['GET', '/api/v1/domains/scope-matrix/grants', 'domains.permissions'],
            ['GET', '/api/v1/domains/scope-matrix/membership', 'domains.members'],
            ['GET', '/api/v1/files', 'files.read'],
            ['POST', '/api/v1/files', 'files.write'],
            ['GET', '/api/v1/messages', 'messages.read'],
            ['POST', '/api/v1/messages', 'messages.write'],
            ['POST', '/api/v1/users', 'users.write'],
        ];

        foreach ($cases as [$method, $uri, $requiredScope]) {
            $response = $this->call($method, $uri, [], [], [], [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            ]);

            $response->assertForbidden();
            $response->assertJsonPath('error.required_scope', $requiredScope);
        }

        $this->assertDatabaseCount('api_tokens', 1);
    }

    public function test_revoking_the_current_primary_token_invalidates_it_for_the_next_request(): void
    {
        $user = $this->makeUser();
        $service = app(ApiTokenService::class);
        $token = $service->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary-self-revoke'
        );

        $tokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $token))
            ->value('id');

        $this->withToken($token)
            ->deleteJson('/api/v1/tokens/'.$tokenId)
            ->assertOk()
            ->assertJsonPath('data.id', $tokenId);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'id' => $tokenId,
            'is_revoked' => true,
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'scope-matrix-'.uniqid(),
            'alias_name' => 'scope-matrix-alias-'.uniqid(),
            'email' => 'scope-matrix-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
