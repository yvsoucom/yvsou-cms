<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Plugins\DelegatedCredentialVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dedicated plugin-to-Core authentication channel.
 *
 * This middleware deliberately does not authenticate a normal Core user or
 * populate Laravel's Auth guard. Controllers must use the delegated subject
 * and perform their own object-level authorization.
 */
final class PluginDelegationMiddleware
{
    public function __construct(
        private readonly DelegatedCredentialVerifier $verifier,
    ) {
    }

    public function handle(Request $request, Closure $next, string $pluginId, string $requiredScope): Response
    {
        if (
            preg_match('/\A[a-z][a-z0-9-]{1,62}\z/D', $pluginId) !== 1
            || preg_match('/\A[a-z][a-z0-9_.:-]{0,63}\z/D', $requiredScope) !== 1
        ) {
            return response()->json(['message' => 'Invalid plugin delegation policy.'], 500);
        }

        $token = $request->header('X-Core-Plugin-Delegation');
        if (!is_string($token) || $token === '' || strlen($token) > 8192) {
            return response()->json(['message' => 'Plugin delegation credential required.'], 401);
        }

        $claims = $this->verifier->verify($token, $pluginId);
        if ($claims === null) {
            return response()->json(['message' => 'Invalid plugin delegation credential.'], 401);
        }

        if (!in_array($requiredScope, $claims['scope'], true)) {
            return response()->json(['message' => 'Plugin delegation scope is insufficient.'], 403);
        }

        $request->attributes->set('plugin_delegation', $claims);

        return $next($request);
    }
}
