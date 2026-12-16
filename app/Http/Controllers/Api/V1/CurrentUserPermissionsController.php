<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainGrantUser;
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

        $domain = DomainManager::query()->where('domainid', $domainId)
            ->where('m_type', 'c')->where('bTrash', false)->first();

        if ($domain === null || !(new DomainService())->isActiveDomainPath((string) $domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }

        $isOwner = (int) $domain->userid === (int) $user->id;
        $isAdmin = $user->isAdmin();
        $isMember = DomainName::query()->where('domainid', $domainId)
            ->where('userid', (int) $user->id)->where('checked', 0)->exists();
        $isGrantedUser = $user->isGrantUser((string) $domainId)
            || DomainGrantUser::query()->where('domainid', $domainId)
                ->where('userid', (int) $user->id)->exists();
        $isGrantedGroup = $user->withingrantgroup((string) $domainId);
        $canView = !(bool) $domain->bHide
            || $isAdmin || $isOwner || $isMember || $isGrantedUser || $isGrantedGroup;

        // Hidden domains remain indistinguishable from missing domains unless
        // the caller has visibility under the same rules as the domain API.
        if (!$canView) {
            return ApiResponse::error('Domain not found', null, 404);
        }

        $payload['domain'] = [
            'id' => (string) $domainId,
            'is_owner' => $isOwner,
            'is_member' => $isMember,
            'is_granted_user' => $isGrantedUser,
            'is_granted_group' => $isGrantedGroup,
            'can_view' => $canView,
            'show_directory' => $user->canDomainRights((string) $domainId, 'SHOWDIR'),
            'read_directory' => $user->canDomainRights((string) $domainId, 'READDIR'),
            'write_directory' => $user->canDomainRights((string) $domainId, 'WRITEDIR'),
            'add_child' => $user->canDomainRights((string) $domainId, 'ADDSUB'),
            // Domain metadata and membership/grant management are owner/admin
            // operations; WRITEDIR must never imply these capabilities.
            'manage_domain' => $user->canUpdateDomainRights((string) $domainId),
            'manage_members' => $isAdmin || $isOwner,
            'manage_permissions' => $isAdmin || $isOwner,
        ];

        return ApiResponse::success($payload, 'Current user permissions fetched');
    }
}
