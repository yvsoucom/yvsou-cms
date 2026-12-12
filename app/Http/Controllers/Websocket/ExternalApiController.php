<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Websocket;

use App\Http\Controllers\Controller;
use App\Services\HttpApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ExternalApiController extends Controller
{
    public function remoteCall(Request $request, HttpApiService $httpApiService): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $payload = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'query' => ['sometimes', 'array', 'max:50'],
        ]);

        $result = $httpApiService->callRemote(
            $payload['url'],
            $payload['query'] ?? []
        );

        if (($result['error'] ?? false) === true) {
            $status = ($result['message'] ?? '') === 'Remote API host is not permitted.' ? 422 : 502;
            return response()->json($result, $status);
        }

        return response()->json($result);
    }
}
