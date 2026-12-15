<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Requests\Api\V1\UpdatePostRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class PostApiTest extends TestCase
{

    private PostController $controller;
    protected function setUp(): void
    {
        parent::setUp();

        $this->controller = app(PostController::class);
    }

    public function test_controller_is_instantiated(): void
    {
        $this->assertInstanceOf(PostController::class, $this->controller);
    }

    public function test_store_post_validation_error_case(): void
    {
        $rules = (new StorePostRequest())->rules();
        $validator = Validator::make([], $rules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('groupid', $validator->errors()->toArray());
        $this->assertArrayHasKey('post_title', $validator->errors()->toArray());
        $this->assertArrayHasKey('post_content', $validator->errors()->toArray());
    }

    public function test_store_post_validation_success_case(): void
    {
        $rules = (new StorePostRequest())->rules();
        $this->assertArrayHasKey('groupid', $rules);
        $this->assertArrayNotHasKey('post_status', $rules);

        // Validate the content fields independently; group existence is covered
        // by the feature-level domain-association integration tests.
        unset($rules['groupid']);
        $validator = Validator::make([
            'post_title' => 'API Post',
            'post_content' => 'Post body',
        ], $rules);

        $this->assertFalse($validator->fails());
    }

    public function test_update_post_validation_success_case(): void
    {
        $rules = (new UpdatePostRequest())->rules();
        $validator = Validator::make(['post_title' => 'Updated'], $rules);

        $this->assertFalse($validator->fails());
    }

    public function test_public_routes_are_accessible_without_auth_middleware(): void
    {
        $indexRoute = $this->resolveRoute('GET', '/api/v1/posts');
        $showRoute = $this->resolveRoute('GET', '/api/v1/posts/1');

        $this->assertNotContains(ApiTokenMiddleware::class, $indexRoute->gatherMiddleware());
        $this->assertNotContains(ApiTokenMiddleware::class, $showRoute->gatherMiddleware());
    }

    public function test_write_routes_require_auth_middleware(): void
    {
        $storeRoute = $this->resolveRoute('POST', '/api/v1/posts');
        $updateRoute = $this->resolveRoute('PUT', '/api/v1/posts/1');
        $destroyRoute = $this->resolveRoute('DELETE', '/api/v1/posts/1');

        $this->assertContains(ApiTokenMiddleware::class, $storeRoute->gatherMiddleware());
        $this->assertContains(ApiTokenMiddleware::class, $updateRoute->gatherMiddleware());
        $this->assertContains(ApiTokenMiddleware::class, $destroyRoute->gatherMiddleware());
    }

    private function resolveRoute(string $method, string $uri)
    {
        $candidates = [$uri];
        if (str_starts_with($uri, '/api/')) {
            $candidates[] = '/api' . $uri;
        }

        foreach ($candidates as $candidate) {
            try {
                return Route::getRoutes()->match(Request::create($candidate, $method));
            } catch (NotFoundHttpException $e) {
                continue;
            }
        }

        $this->fail("Route {$method} {$uri} is missing");
    }
}
