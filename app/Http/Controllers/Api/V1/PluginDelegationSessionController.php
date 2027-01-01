<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PluginDelegationSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class PluginDelegationSessionController extends Controller
{
    public function issueToken(Request $request, string $plugin, PluginDelegationSessionService $sessions): JsonResponse
    {
        $identity = $request->attributes->get('plugin_identity');
        if (!is_array($identity) || !isset($identity['id'], $identity['key_id'])) {
            return response()->json(['success' => false, 'message' => 'Plugin identity required.'], 401);
        }
        $input = $request->validate([
            'session_handle' => ['required', 'string', 'min:32', 'max:256'],
            'operation' => ['required', 'string', 'in:shortcodes.render,filters.apply'],
            'resource' => ['required', 'string', 'max:128'],
        ]);
        try {
            $token = $sessions->issueToken(
                $input['session_handle'],
                $identity,
                $plugin,
                $input['operation'],
                $input['resource'],
            );
        } catch (RuntimeException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 403)
                ->header('Cache-Control', 'no-store, private');
        }
        return response()->json([
            'success' => true,
            'delegation_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 60,
            'single_use' => true,
            'operation' => $input['operation'],
            'resource' => $input['resource'],
        ])->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
