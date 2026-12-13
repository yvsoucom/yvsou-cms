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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiTokenGuardIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_guard_resolves_a_valid_bearer_token(): void
    {
        $user = User::query()->create([
            'name' => 'guard-test-user',
            'alias_name' => 'guard-test-user',
            'email' => 'guard-test-' . uniqid() . '@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);

        $token = app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['users.read'],
            'guard-integration'
        );

        $request = Request::create('/api/v1/auth/me', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);
        $this->app->instance('request', $request);
        Auth::forgetGuards();

        $this->assertSame($user->id, Auth::guard('api')->id());
    }
}
