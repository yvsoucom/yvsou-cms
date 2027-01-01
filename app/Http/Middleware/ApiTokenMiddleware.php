<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2026-05-05
*
* SPDX-License-Identifier: GPL-3.0-or-later
* License: Dual Licensed – GPLv3 or Commercial
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* As an alternative to GPLv3, commercial licensing is available for organizations
* or individuals requiring proprietary usage, private modifications, or support.
*
* Contact: yvsoucom@gmail.com
* GPL License: https://www.gnu.org/licenses/gpl-3.0.html
*/


declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use App\Services\PluginDelegationService;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApiTokenMiddleware
{
    public function __construct(private readonly ApiTokenService $tokenService, private readonly ?PluginRequestAuthentication $pluginRequests = null, private readonly ?PluginBearerMiddleware $pluginBearer = null, private readonly ?PluginDelegationService $delegations = null)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->headers->has('X-Plugin-Registration-Id')
            || $request->headers->has('X-Plugin-Key-Id')
            || $request->headers->has('X-Plugin-Signature')) {
            if ($this->pluginRequests === null || $this->pluginBearer === null || $this->delegations === null) {
                return response()->json(['success' => false, 'message' => 'Plugin authentication is unavailable.'], 401);
            }
            $authenticated = false;
            $result = $this->pluginRequests->handle($request, function (Request $signed) use (&$authenticated) {
                return $this->pluginBearer->handle($signed, function () use (&$authenticated) {
                    $authenticated = true;
                    return true;
                });
            });
            if ($result !== true || !$authenticated) return $result;
            $identity = $request->attributes->get('plugin_identity');
            $proxyToken = (string) $request->header('X-User-Proxy-Token');
            $namespace = is_array($identity) ? (string) ($identity['namespace'] ?? '') : '';
            if (!is_array($identity) || $namespace === '' || $proxyToken === '') {
                return response()->json(['success' => false, 'message' => 'Plugin identity and user proxy token are required.'], 401);
            }
            $delegation = $this->delegations->consume($proxyToken, $namespace);
            if (!is_array($delegation)) {
                return response()->json(['success' => false, 'message' => 'User proxy token is invalid, expired, replayed, or revoked.'], 401);
            }
            $expectedResource = 'api:' . strtoupper($request->method()) . ':' . $request->getPathInfo();
            if (!hash_equals((string) ($delegation['resource'] ?? ''), $expectedResource)) {
                return response()->json(['success' => false, 'message' => 'User proxy token is bound to a different API operation or resource.'], 403);
            }
            $user = User::query()->find((int) $delegation['subject_id']);
            if (!$user instanceof User) {
                return response()->json(['success' => false, 'message' => 'Delegated user no longer exists.'], 401);
            }
            \Illuminate\Support\Facades\Auth::setUser($user);
            $request->attributes->set('delegated_user_context', $delegation);
            $request->attributes->set('api_auth_mode', 'plugin');
            return $next($request);
        }

        $token = (string) $request->bearerToken();
        if ($token === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
                'data' => null,
                'error' => ['token' => ['Missing bearer token']],
            ], 401);
        }

        $user = $this->tokenService->resolveUser($token);
        if ($user === null) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
                'data' => null,
                'error' => ['token' => ['Invalid or expired token']],
            ], 401);
        }

        Auth::setUser($user);

        return $next($request);
    }
}
