<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;

class OptionalApiTokenMiddleware
{
    public function handle(Request $request, Closure $next, string $scope = ''): mixed
    {
        if ($request->headers->has('X-Plugin-Registration-Id') || $request->headers->has('X-Plugin-Key-Id') || $request->headers->has('X-Plugin-Signature')) {
            return app(ApiTokenMiddleware::class)->handle($request, function (Request $authenticated) use ($next, $scope) {
                $delegated = $authenticated->attributes->get('delegated_user_context');
                if (!is_array($delegated) || !in_array($scope, (array) ($delegated['scopes'] ?? []), true)) {
                    return ApiResponse::error('Delegated plugin token lacks the required Core API scope', ['required_scope' => $scope], 403);
                }
                return $next($authenticated);
            });
        }
        $token = (string) $request->bearerToken();
        if ($token === '') {
            return $next($request);
        }

        $service = app(ApiTokenService::class);
        $user = $service->resolveUser($token);
        if (!$user) {
            return ApiResponse::error('Invalid or expired bearer token', null, 401);
        }

        if ($scope !== '') {
            $scopes = $service->getScopes($token);
            if (!in_array('*', $scopes, true) && !in_array($scope, $scopes, true)) {
                return ApiResponse::error('Token does not include the required scope', [
                    'required_scope' => $scope,
                ], 403);
            }
        }

        auth()->setUser($user);

        return $next($request);
    }
}
