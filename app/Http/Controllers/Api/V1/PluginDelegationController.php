<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

final class PluginDelegationController extends Controller
{
    public function introspect(Request $request, string $plugin): JsonResponse
    {
        // Bearer-only introspection has a first-use theft race: the first
        // caller can consume a stolen delegation before the intended plugin.
        // Keep this endpoint closed until a trusted transport adapter supplies
        // a verified, exact-instance mTLS peer identity.
        return response()->json([
            'success' => false,
            'message' => 'Plugin introspection is unavailable until authenticated instance mTLS is enforced.',
        ], 503)->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
