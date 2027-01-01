<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PluginDelegationService;
use App\Services\PluginRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PluginDelegationController extends Controller
{
    public function introspect(Request $request, string $plugin, PluginDelegationService $delegations, PluginRegistrationService $registrations): JsonResponse
    {
        $identity = $request->attributes->get('plugin_identity');
        if (!is_array($identity) || !isset($identity['id'])
            || !$registrations->identityMatchesNamespace((string) $identity['id'], $plugin)) {
            return response()->json(['success' => false, 'message' => 'Plugin identity is not registered for this namespace.'], 403)
                ->header('Cache-Control', 'no-store, private');
        }

        $input = $request->validate(['delegation_token' => ['required', 'string', 'max:256']]);
        $delegation = $delegations->consume($input['delegation_token'], $plugin);
        if ($delegation === null) {
            return response()->json(['success' => false, 'message' => 'Delegation is invalid, expired, already consumed, or no longer authorized.'], 401)
                ->header('Cache-Control', 'no-store, private');
        }

        return response()->json(['success' => true] + $delegation)
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
