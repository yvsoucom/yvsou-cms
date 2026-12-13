<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Http\Middleware\ApiRequestAuditMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use RuntimeException;
use Tests\TestCase;

class ApiRequestAuditMiddlewareTest extends TestCase
{
    private bool $createdAuditTable = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('api_request_logs')) {
            $this->createdAuditTable = true;
            Schema::create('api_request_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('request_id')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('method', 10);
            $table->string('route', 255)->nullable();
            $table->unsignedSmallInteger('status_code');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable();
            });
        }

        DB::table('api_request_logs')->delete();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('api_request_logs')) {
            DB::table('api_request_logs')->delete();
        }

        if ($this->createdAuditTable) {
            Schema::dropIfExists('api_request_logs');
        }
        parent::tearDown();
    }

    public function test_request_is_logged_without_query_string_or_body_and_receives_request_id(): void
    {
        $request = Request::create('/api/v1/posts/42?access_token=must-not-be-logged', 'GET');
        $request->setRouteResolver(fn () => new class {
            public function uri(): string
            {
                return 'api/v1/posts/{id}';
            }
        });

        $response = (new ApiRequestAuditMiddleware())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));

        $log = DB::table('api_request_logs')->first();
        $this->assertNotNull($log);
        $this->assertSame('GET', $log->method);
        $this->assertSame('api/v1/posts/{id}', $log->route);
        $this->assertSame(200, (int) $log->status_code);
        $this->assertStringNotContainsString('access_token', $log->route);
        $this->assertSame($response->headers->get('X-Request-Id'), $log->request_id);
    }

    public function test_http_exception_status_is_preserved_in_audit_log(): void
    {
        $request = Request::create('/api/v1/private-resource', 'GET');

        try {
            (new ApiRequestAuditMiddleware())->handle(
                $request,
                fn () => throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException(),
            );
            $this->fail('Expected not-found exception was not rethrown');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            $this->assertSame(404, (int) DB::table('api_request_logs')->value('status_code'));
        }
    }

    public function test_unhandled_exception_is_audited_before_being_rethrown(): void
    {
        $request = Request::create('/api/v1/posts', 'POST');

        try {
            (new ApiRequestAuditMiddleware())->handle(
                $request,
                fn () => throw new RuntimeException('test failure'),
            );
            $this->fail('Expected exception was not rethrown');
        } catch (RuntimeException $exception) {
            $this->assertSame('test failure', $exception->getMessage());
        }

        $this->assertSame(500, (int) DB::table('api_request_logs')->value('status_code'));
    }
}
