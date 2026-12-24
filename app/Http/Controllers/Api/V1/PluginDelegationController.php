<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ApiTokenService;
use App\Services\PluginInstanceCredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PluginDelegationController extends Controller
{
    public function __construct(
        private readonly ApiTokenService $tokens,
        private readonly PluginInstanceCredentialService $instances,
    ) {
    }

    public function introspect(Request $request, string $plugin): JsonResponse
    {
        $instanceId = (string) $request->header('X-Plugin-Instance-ID', '');
        $instanceSecret = (string) $request->header('X-Plugin-Instance-Secret', '');
        $delegation = (string) $request->bearerToken();

        // The claimed ID is only a lookup key. It becomes authenticated only
        // when the secret hash matches the active record for this route plugin.
        if (!$this->instances->authenticate($plugin, $instanceId, $instanceSecret)) {
            return $this->unauthorized();
        }

        $identity = $this->tokens->resolveDelegation($delegation, $plugin, $instanceId);
        if ($identity === null) {
            return $this->unauthorized();
        }

        return response()->json([
            'success' => true,
            'data' => $identity + ['instance_id' => $instanceId],
        ])->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Plugin authentication failed.',
        ], 401)->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
