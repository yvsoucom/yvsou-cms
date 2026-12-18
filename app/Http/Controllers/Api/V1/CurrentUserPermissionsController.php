<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Services\ApiTokenService;
use App\Services\DomainService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CurrentUserPermissionsController extends Controller
{
    public function __construct(private readonly ApiTokenService $tokenService)
    {
    }

    /**
     * Return this bearer token's API scopes and, optionally, effective rights
     * for one active domain. API scopes are not domain-level grants.
     */
    public function show(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'domain_id' => ['sometimes', 'required', 'string', 'max:600', 'regex:/^[0-9]+(?:\.[0-9]+)*$/'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed', $validator->errors(), 422);
        }

        $user = $request->user();
        $scopes = $this->tokenService->getScopes((string) $request->bearerToken());
        $payload = [
            'user' => [
                'id' => (int) $user->id,
                'role' => (string) $user->role,
                'is_admin' => $user->isAdmin(),
            ],
            'api_scopes' => $scopes,
            'domain' => null,
        ];

        $domainId = $request->query('domain_id');
        if ($domainId === null) {
            return ApiResponse::success($payload, 'Current user permissions fetched');
        }

        if (!in_array('domains.read', $scopes, true)) {
            return ApiResponse::error('Insufficient API scope', null, 403);
        }

        $access = app(DomainAccessService::class);
        $domain = $access->findActiveDomain((string) $domainId);

        if ($domain === null || !$access->canView($user, $domain)) {
            // Hidden domains remain indistinguishable from missing domains.
            return ApiResponse::error('Domain not found', null, 404);
        }

        $payload['domain'] = [
            'id' => (string) $domainId,
            ...$access->capabilities($user, $domain),
        ];

        return ApiResponse::success($payload, 'Current user permissions fetched');
    }
}
