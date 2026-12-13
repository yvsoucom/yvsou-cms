<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Middleware\CheckScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ExtendedApiRouteTest extends TestCase
{
    public function test_extended_api_routes_are_registered(): void
    {
        $routes = [
            ['GET', '/api/v1/tokens'],
            ['POST', '/api/v1/tokens'],
            ['DELETE', '/api/v1/tokens/1'],
            ['GET', '/api/v1/search?q=laravel'],
            ['GET', '/api/v1/files'],
            ['POST', '/api/v1/files'],
            ['GET', '/api/v1/files/1'],
            ['DELETE', '/api/v1/files/1'],
            ['GET', '/api/v1/messages'],
            ['POST', '/api/v1/messages'],
            ['GET', '/api/v1/messages/1'],
            ['PATCH', '/api/v1/messages/1/read'],
            ['DELETE', '/api/v1/messages/1'],
            ['GET', '/api/v1/domains/group-1/grants'],
            ['GET', '/api/v1/domains/group-1/membership'],
            ['POST', '/api/v1/domains/group-1/membership'],
            ['DELETE', '/api/v1/domains/group-1/membership'],
            ['GET', '/api/v1/domains/group-1/members'],
            ['GET', '/api/v1/domains/group-1/membership-requests'],
            ['PATCH', '/api/v1/domains/group-1/membership-requests/2/approve'],
            ['DELETE', '/api/v1/domains/group-1/members/2'],
            ['GET', '/api/v1/notifications'],
            ['GET', '/api/v1/notifications/unread-count'],
            ['PATCH', '/api/v1/notifications/1/read'],
            ['POST', '/api/v1/domains/group-1/grants'],
            ['DELETE', '/api/v1/domains/group-1/grants/user/1'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->assertNotNull(
                $this->resolveRoute($method, $uri),
                "Missing API route {$method} {$uri}"
            );
        }
    }

    public function test_extended_write_routes_require_bearer_authentication_and_scopes(): void
    {
        $cases = [
            ['GET', '/api/v1/tokens', 'tokens.manage'],
            ['GET', '/api/v1/admin/api-usage', 'tokens.manage'],
            ['POST', '/api/v1/tokens', 'tokens.manage'],
            ['DELETE', '/api/v1/tokens/1', 'tokens.manage'],
            ['POST', '/api/v1/files', 'files.write'],
            ['DELETE', '/api/v1/files/1', 'files.write'],
            ['POST', '/api/v1/messages', 'messages.write'],
            ['PATCH', '/api/v1/messages/1/read', 'messages.write'],
            ['POST', '/api/v1/domains/group-1/grants', 'domains.permissions'],
            ['POST', '/api/v1/domains/group-1/membership', 'domains.members'],
            ['GET', '/api/v1/domains/group-1/members', 'domains.members'],
            ['GET', '/api/v1/notifications', 'messages.read'],
        ];

        foreach ($cases as [$method, $uri, $scope]) {
            $route = $this->resolveRoute($method, $uri);
            $middleware = implode('|', $route->gatherMiddleware());

            $this->assertStringContainsString(ApiTokenMiddleware::class, $middleware);
            if ($scope !== null) {
                $this->assertStringContainsString('scope:', $middleware);
                $this->assertStringContainsString($scope, $middleware);
            }
        }
    }

    public function test_public_search_does_not_require_a_bearer_token(): void
    {
        $route = $this->resolveRoute('GET', '/api/v1/search?q=laravel');
        $middleware = $route->gatherMiddleware();

        $this->assertNotContains(ApiTokenMiddleware::class, $middleware);
    }

    private function resolveRoute(string $method, string $uri)
    {
        try {
            return Route::getRoutes()->match(Request::create($uri, $method));
        } catch (NotFoundHttpException $exception) {
            $this->fail("Route {$method} {$uri} is missing");
        }
    }
}
