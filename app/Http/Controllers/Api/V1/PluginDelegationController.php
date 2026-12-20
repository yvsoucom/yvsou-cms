<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ApiTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PluginDelegationController extends Controller
{
    public function introspect(Request $request, string $plugin, ApiTokenService $tokens): JsonResponse
    {
        $credential = (string) $request->bearerToken();
        $delegation = $tokens->resolveDelegation($credential, $plugin);

        if ($delegation === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid, expired, revoked, or wrong-audience delegation token.',
            ], 401)->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
        }

        return response()->json([
            'success' => true,
            'data' => $delegation,
        ])->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
