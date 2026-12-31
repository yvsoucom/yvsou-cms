<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PluginRegistration;
use App\Services\PluginRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class PluginRegistrationController extends Controller
{
    public function register(Request $request, PluginRegistrationService $service): JsonResponse
    {
        $input = $request->validate([
            'plugin_slug' => ['required', 'string', 'max:64'],
            'deployment_type' => ['required', 'in:local,remote'],
            'public_key' => ['required', 'string', 'max:128'],
            'nonce' => ['required', 'string', 'min:16', 'max:128'],
            'timestamp' => ['required', 'integer'],
            'signature' => ['required', 'string', 'max:128'],
        ]);

        try {
            $result = $service->requestRegistration($input);
            $status = ($result['registration']['status'] ?? '') === 'approved' ? 200 : 202;
            return response()->json(['success' => true] + $result, $status)
                ->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Registration could not be verified.'], 422)
                ->header('Cache-Control', 'no-store, private');
        }
    }

    public function updateMetadata(Request $request, PluginRegistrationService $service): JsonResponse
    {
        $input = $request->validate([
            'key_id' => ['required', 'string', 'size:32'],
            'metadata' => ['required', 'array'],
            'nonce' => ['required', 'string', 'min:16', 'max:128'],
            'timestamp' => ['required', 'integer'],
            'signature' => ['required', 'string', 'max:128'],
        ]);

        try {
            $result = $service->updateRuntimeMetadata(
                $input['key_id'],
                $input['metadata'],
                $input['signature'],
                $input['nonce'],
                (int) $input['timestamp'],
                (string) $request->ip(),
            );
            return response()->json(['success' => true] + $result)
                ->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Runtime metadata could not be verified.'], 403)
                ->header('Cache-Control', 'no-store, private');
        }
    }

    public function approve(Request $request, int $id, PluginRegistrationService $service): JsonResponse
    {
        $input = $request->validate([
            'scopes' => ['sometimes', 'array', 'max:64'],
            'scopes.*' => ['string', 'max:96'],
        ]);
        try {
            return response()->json([
                'success' => true,
                'approval' => $service->approve($id, $input['scopes'] ?? []),
            ])->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Plugin approval failed.'], 422);
        }
    }

    public function revoke(int $id, PluginRegistrationService $service): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'revocation' => $service->revoke($id),
            ])->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Plugin revocation failed.'], 422);
        }
    }

    public function index(PluginRegistrationService $service): JsonResponse
    {
        return response()->json([
            'registrations' => PluginRegistration::query()->orderByDesc('created_at')->get([
                'id', 'plugin_slug', 'key_id', 'deployment_type', 'status',
                'approved_scopes', 'runtime_metadata', 'observed_ip',
                'approved_at', 'revoked_at', 'last_seen_at', 'created_at',
            ]),
        ])->header('Cache-Control', 'no-store, private');
    }
}        return response()->json([\n            'registrations' => $service->all(),\n        ])->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Plugin approval failed.'], 422);
        }
    }

    public function revoke(int $id, PluginRegistrationService $service): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'revocation' => $service->revoke($id),
            ])->header('Cache-Control', 'no-store, private');
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Plugin revocation failed.'], 422);
        }
    }

    public function index(PluginRegistrationService $service): JsonResponse
    {
        return response()->json([
            'registrations' => PluginRegistration::query()->orderByDesc('created_at')->get([
                'id', 'plugin_slug', 'key_id', 'deployment_type', 'status',
                'approved_scopes', 'runtime_metadata', 'observed_ip',
                'approved_at', 'revoked_at', 'last_seen_at', 'created_at',
            ]),
        ])->header('Cache-Control', 'no-store, private');
    }
}
