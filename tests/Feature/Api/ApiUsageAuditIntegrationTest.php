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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiUsageAuditIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_request_is_persisted_and_returns_request_id(): void
    {
        $response = $this->getJson('/api/v1/posts');

        $response->assertOk()->assertHeader('X-Request-Id');
        $this->assertDatabaseHas('api_request_logs', [
            'request_id' => $response->headers->get('X-Request-Id'),
            'method' => 'GET',
            'route' => 'api/v1/posts',
            'status_code' => 200,
        ]);
    }

    public function test_administrator_can_review_usage_logs_with_primary_token(): void
    {
        $admin = $this->makeUser('admin', 'admin');
        $token = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['users.read', 'tokens.manage'],
            'admin-primary'
        );
        DB::table('api_request_logs')->insert([
            'request_id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $admin->id,
            'method' => 'GET',
            'route' => 'api/v1/posts',
            'status_code' => 200,
            'ip' => '127.0.0.1',
            'duration_ms' => 4,
            'created_at' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/api-usage')
            ->assertOk()
            ->assertJsonFragment(['route' => 'api/v1/posts']);
    }

    public function test_non_administrator_cannot_review_usage_logs_even_with_scope(): void
    {
        $user = $this->makeUser('ordinary-user', 'user');
        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read', 'tokens.manage'],
            'primary'
        );

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/api-usage')
            ->assertForbidden();
    }

    private function makeUser(string $prefix, string $role): User
    {
        return User::query()->create([
            'name' => $prefix.'-'.uniqid(),
            'alias_name' => $prefix.'-alias-'.uniqid(),
            'email' => $prefix.'-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => $role,
        ]);
    }
}
