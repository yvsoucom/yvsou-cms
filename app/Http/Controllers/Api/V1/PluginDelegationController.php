<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

final class PluginDelegationController extends Controller
{
    public function introspect(Request $request, string $plugin): JsonResponse
    {
        // Static per-plugin bearer secrets do not prove possession of the
        // registered instance key and are vulnerable to credential theft.
        // Keep this endpoint closed until the Supervisor-backed signed
        // instance-authentication protocol is wired end-to-end.
        return response()->json([
            'success' => false,
            'message' => 'Plugin authentication is unavailable until instance public-key verification is enforced.',
        ], 503)
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
