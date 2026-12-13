<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Http\Controllers\Api\V1\Support\ApiTokenService;
use App\Http\Middleware\CheckScope;
use App\Models\User;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class ApiScopeMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_scope_middleware_allows_a_token_with_the_required_scope(): void
    {
        $user = new User();
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('valid-token')->andReturn($user);
        $service->shouldReceive('getScopes')->once()->with('valid-token')->andReturn(['posts.read']);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer valid-token',
        ]);
        $response = (new CheckScope())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_scope_middleware_rejects_a_token_without_the_required_scope(): void
    {
        $user = new User();
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('limited-token')->andReturn($user);
        $service->shouldReceive('getScopes')->once()->with('limited-token')->andReturn(['users.read']);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer limited-token',
        ]);
        $response = (new CheckScope())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(403, $response->getStatusCode());
    }
}
