<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Http\Controllers\Api\V1\Support\ApiTokenService;
use App\Http\Middleware\OptionalApiTokenMiddleware;
use App\Models\User;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class OptionalApiTokenMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_anonymous_public_read_is_allowed_without_resolving_a_token(): void
    {
        $response = (new OptionalApiTokenMiddleware())->handle(
            Request::create('/api/v1/posts', 'GET'),
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_invalid_optional_bearer_token_is_rejected(): void
    {
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('invalid-token')->andReturn(null);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer invalid-token',
        ]);

        $response = (new OptionalApiTokenMiddleware())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_valid_token_without_read_scope_is_rejected(): void
    {
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('limited-token')->andReturn(new User());
        $service->shouldReceive('getScopes')->once()->with('limited-token')->andReturn(['users.read']);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer limited-token',
        ]);

        $response = (new OptionalApiTokenMiddleware())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_valid_token_with_read_scope_is_allowed_and_authenticated(): void
    {
        $user = new User();
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('read-token')->andReturn($user);
        $service->shouldReceive('getScopes')->once()->with('read-token')->andReturn(['posts.read']);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer read-token',
        ]);

        $response = (new OptionalApiTokenMiddleware())->handle(
            $request,
            function () use ($user) {
                $this->assertSame($user, auth()->user());
                return response()->json(['ok' => true]);
            },
            'posts.read'
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_wildcard_scope_is_allowed(): void
    {
        $user = new User();
        $service = Mockery::mock(ApiTokenService::class);
        $service->shouldReceive('resolveUser')->once()->with('admin-token')->andReturn($user);
        $service->shouldReceive('getScopes')->once()->with('admin-token')->andReturn(['*']);
        $this->app->instance(ApiTokenService::class, $service);

        $request = Request::create('/api/v1/posts', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer admin-token',
        ]);

        $response = (new OptionalApiTokenMiddleware())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            'posts.read'
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
