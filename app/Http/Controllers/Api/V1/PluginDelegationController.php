<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\ApiTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PluginDelegationController extends Controller
{
    public function __construct(private readonly ApiTokenService $tokens) {}

    public function introspect(Request $request, string $plugin): JsonResponse
    {
        $configured = config("plugins.credentials.{$plugin}");
        $provided = (string) $request->bearerToken();
        if (!is_string($configured) || $configured === '' || $provided === ''
            || !hash_equals($configured, $provided)) return $this->unauthorized();

        $delegation = (string) $request->header('X-User-Delegation', '');
        $identity = $this->tokens->resolveDelegation($delegation, $plugin);
        if ($identity === null) return $this->unauthorized();

        return response()->json(['success' => true, 'data' => $identity])
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Plugin authentication failed.'], 401)
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
