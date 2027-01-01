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

class CheckScope
{
    public function handle(Request $request, Closure $next, string $scope): mixed
    {
        $delegated = $request->attributes->get('delegated_user_context');
        if (is_array($delegated)) {
            if (!in_array($scope, (array) ($delegated['scopes'] ?? []), true)) {
                return ApiResponse::error('Delegated plugin token lacks the required Core API scope', ['required_scope' => $scope], 403);
            }
            return $next($request);
        }
        $token = (string) $request->bearerToken();
        if ($token === '') {
            return ApiResponse::error('Unauthorized', null, 401);
        }

        $service = app(ApiTokenService::class);
        $user = $service->resolveUser($token);
        if (!$user) {
            return ApiResponse::error('Unauthorized', null, 401);
        }

        $scopes = $service->getScopes($token);
        if (!in_array('*', $scopes, true) && !in_array($scope, $scopes, true)) {
            return ApiResponse::error('Token does not include the required scope', [
                'required_scope' => $scope,
            ], 403);
        }

        auth()->setUser($user);

        return $next($request);
    }
}
