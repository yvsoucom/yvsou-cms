<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiRequestAuditMiddleware
{
    public function handle(Request $request, Closure $next): mixed
    {
        $startedAt = microtime(true);
        $requestId = (string) Str::uuid();
        $request->attributes->set('api_request_id', $requestId);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->record($request, $requestId, $this->statusFor($exception), $startedAt);
            throw $exception;
        }

        $this->record($request, $requestId, $response->getStatusCode(), $startedAt);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }

    private function statusFor(Throwable $exception): int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }
        if ($exception instanceof ValidationException) {
            return $exception->status;
        }
        if ($exception instanceof AuthenticationException) {
            return 401;
        }
        if ($exception instanceof AuthorizationException) {
            return 403;
        }
        if ($exception instanceof ModelNotFoundException) {
            return 404;
        }

        return 500;
    }

    private function record(Request $request, string $requestId, int $statusCode, float $startedAt): void
    {
        try {
            DB::table('api_request_logs')->insert([
                'request_id' => $requestId,
                'user_id' => auth()->id(),
                'method' => strtoupper($request->method()),
                // Store the route template, not user-controlled path/query values.
                'route' => $request->route()?->uri(),
                'status_code' => $statusCode,
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
                'duration_ms' => max(0, (int) round((microtime(true) - $startedAt) * 1000)),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // Audit storage must not turn an otherwise successful API request into a 500.
            report($exception);
        }
    }
}
