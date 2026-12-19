<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Services\ApiTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiTokenController extends Controller
{
    private const ALLOWED_SCOPES = [
        // tokens.manage is reserved for login-issued primary credentials.
        'users.read', 'users.write',
        'posts.read', 'posts.write',
        'comments.read', 'comments.write',
        'domains.read', 'domains.write', 'domains.permissions', 'domains.members',
        'files.read', 'files.write',
        'bookings.read', 'bookings.write',
        'messages.read', 'messages.write',
        'search.read', 'settings.manage',
        'demo.tasks.read', 'demo.tasks.write',
    ];

    public function index(Request $request): JsonResponse
    {
        $tokens = ApiToken::query()
            ->where('user_id', (int) $request->user()->id)
            ->orderByDesc('id')
            ->get([
                'id', 'name', 'type', 'scopes', 'ip', 'last_used_at',
                'expires_at', 'is_revoked', 'created_at',
            ]);

        return ApiResponse::success($tokens, 'API tokens fetched');
    }

    public function store(Request $request, ApiTokenService $service): JsonResponse
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'distinct', 'in:' . implode(',', self::ALLOWED_SCOPES)],
            'expires_in_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ]);

        $expiresIn = (int) ($payload['expires_in_days'] ?? 30);
        $plainToken = $service->issue(
            $request->user(),
            'user',
            $payload['scopes'],
            $payload['name'],
            $expiresIn
        );
        $tokenId = ApiToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->value('id');

        return ApiResponse::success([
            'id' => $tokenId,
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'name' => $payload['name'],
            'scopes' => $payload['scopes'],
            'expires_in_days' => $expiresIn,
        ], 'API token created. Copy it now; it will not be shown again.', 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $token = ApiToken::query()->where('user_id', (int) $request->user()->id)
            ->whereKey($id)->first();

        if (!$token) {
            return ApiResponse::error('API token not found', null, 404);
        }

        $token->update(['is_revoked' => true]);

        return ApiResponse::success(['id' => $id], 'API token revoked');
    }
}
