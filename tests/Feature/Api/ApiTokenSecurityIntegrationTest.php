<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\V1\Support\ApiTokenService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiTokenSecurityIntegrationTest extends TestCase
{
    use RefreshDatabase;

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
