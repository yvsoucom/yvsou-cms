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
use App\Support\Api\ApiResponse;
use App\Services\DomainService;
use App\Services\DomainAdministrationService;
use App\Services\DomainMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DomainMembershipController extends Controller
{
    public function status(Request $request, string $domainId): JsonResponse
    {
        $status = app(DomainMembershipService::class)->status($request->user(), $domainId);
        if ($status === null) {
            return ApiResponse::error('Domain not found', null, 404);
        }

        return ApiResponse::success([
            'domain_id' => $domainId,
            'status' => $status,
            'state' => match ($status) {
                0 => 'member',
                1 => 'blocked',
                2 => 'pending',
                default => 'not_a_member',
            },
        ], 'Membership status fetched');
    }

    public function join(Request $request, string $domainId): JsonResponse
    {
        $result = app(DomainMembershipService::class)->join($request->user(), $domainId);

        if ($result['outcome'] === 'domain_not_found') {
            return ApiResponse::error('Domain not found', null, 404);
        }

        if ($result['outcome'] === 'blocked') {
            return ApiResponse::error('Membership is blocked', null, 403);
        }

        $status = (int) $result['status'];
        $state = $status === 2 ? 'pending' : 'member';

        if ($result['outcome'] === 'existing') {
            return ApiResponse::success([
                'domain_id' => $domainId,
                'status' => $status,
                'state' => $state,
            ], 'Membership already exists');
        }

        return ApiResponse::success([
            'domain_id' => $domainId,
            'status' => $status,
            'state' => $state,
        ], $status === 2 ? 'Membership request submitted' : 'Joined domain', $status === 2 ? 202 : 201);
    }

    public function leave(Request $request, string $domainId): JsonResponse
    {
        $outcome = app(DomainMembershipService::class)->leave($request->user(), $domainId);

        return match ($outcome) {
            'domain_not_found' => ApiResponse::error('Domain not found', null, 404),
            'membership_not_found' => ApiResponse::error('Membership not found', null, 404),
            'blocked' => ApiResponse::error('Blocked membership can only be cleared by the domain owner or an administrator', null, 403),
            default => ApiResponse::success(['domain_id' => $domainId], 'Left domain'),
        };
    }

    public function members(Request $request, string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!app(DomainAdministrationService::class)->canManage($request->user(), $domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $members = DB::table('domain_names')
            ->join('users', 'domain_names.userid', '=', 'users.id')
            ->where('domain_names.domainid', $domainId)
            ->where('domain_names.checked', 0)
            ->select([
                'users.id',
                'users.name',
                'users.alias_name',
                'domain_names.name4group',
            ])->orderBy('users.id')->paginate(50);

        return ApiResponse::success($members, 'Domain members fetched');
    }

    public function requests(Request $request, string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!app(DomainAdministrationService::class)->canManage($request->user(), $domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $requests = DB::table('domain_names')
            ->join('users', 'domain_names.userid', '=', 'users.id')
            ->where('domain_names.domainid', $domainId)
            ->where('domain_names.checked', 2)
            ->select([
                'users.id',
                'users.name',
                'users.alias_name',
                'domain_names.name4group',
            ])->orderBy('users.id')->paginate(50);

        return ApiResponse::success($requests, 'Membership requests fetched');
    }

    public function approve(Request $request, string $domainId, int $userId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!app(DomainAdministrationService::class)->canManage($request->user(), $domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $updated = app(DomainMembershipService::class)->approvePending($domainId, [$userId]);

        return $updated
            ? ApiResponse::success(['domain_id' => $domainId, 'user_id' => $userId], 'Membership approved')
            : ApiResponse::error('Pending membership request not found', null, 404);
    }

    public function remove(Request $request, string $domainId, int $userId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!app(DomainAdministrationService::class)->canManage($request->user(), $domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }
        $outcome = app(DomainMembershipService::class)->remove($domainId, $userId);

        return match ($outcome) {
            'domain_not_found' => ApiResponse::error('Domain not found', null, 404),
            'owner' => ApiResponse::error('The domain owner cannot be removed from the domain', null, 409),
            'membership_not_found' => ApiResponse::error('Membership not found', null, 404),
            default => ApiResponse::success(['domain_id' => $domainId, 'user_id' => $userId], 'Member removed'),
        };
    }
}
