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
use App\Models\User;
use App\Support\Api\ApiResponse;
use App\Services\DomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DomainMembershipController extends Controller
{
    public function status(Request $request, string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }

        $membership = DomainName::query()->where('domainid', $domainId)
            ->where('userid', (int) $request->user()->id)->first();

        $status = $membership ? (int) $membership->checked : -1;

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
        return DB::transaction(function () use ($request, $domainId): JsonResponse {
            // Serialize membership creation for this domain. The unique
            // (domainid, userid) index remains the final duplicate safeguard.
            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('bTrash', false)
                ->lockForUpdate()
                ->first();

            if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
                return ApiResponse::error('Domain not found', null, 404);
            }

            $userId = (int) $request->user()->id;
            $existing = DomainName::query()->where('domainid', $domainId)
                ->where('userid', $userId)->first();

            if ($existing) {
                if ((int) $existing->checked === 1) {
                    return ApiResponse::error('Membership is blocked', null, 403);
                }

                return ApiResponse::success([
                    'domain_id' => $domainId,
                    'status' => (int) $existing->checked,
                    'state' => (int) $existing->checked === 2 ? 'pending' : 'member',
                ], 'Membership already exists');
            }

            $status = (bool) $domain->bHide ? 2 : 0;
            DomainName::query()->create([
                'domainid' => $domainId,
                'userid' => $userId,
                'checked' => $status,
                'name4group' => (string) ($request->user()->alias_name ?? $request->user()->name),
            ]);

            return ApiResponse::success([
                'domain_id' => $domainId,
                'status' => $status,
                'state' => $status === 2 ? 'pending' : 'member',
            ], $status === 2 ? 'Membership request submitted' : 'Joined domain', $status === 2 ? 202 : 201);
        });
    }

    public function leave(Request $request, string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)
            ->where('m_type', 'c')->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }

        $membership = DomainName::query()->where('domainid', $domainId)
            ->where('userid', (int) $request->user()->id)->first();

        if (!$membership) {
            return ApiResponse::error('Membership not found', null, 404);
        }

        if ((int) $membership->checked === 1) {
            return ApiResponse::error('Blocked membership can only be cleared by the domain owner or an administrator', null, 403);
        }

        $membership->delete();

        return ApiResponse::success(['domain_id' => $domainId], 'Left domain');
    }

    public function members(string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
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

    public function requests(string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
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

    public function approve(string $domainId, int $userId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $updated = DomainName::query()->where('domainid', $domainId)
            ->where('userid', $userId)->where('checked', 2)
            ->update(['checked' => 0]);

        return $updated
            ? ApiResponse::success(['domain_id' => $domainId, 'user_id' => $userId], 'Membership approved')
            : ApiResponse::error('Pending membership request not found', null, 404);
    }

    public function remove(string $domainId, int $userId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }
        if ((int) $domain->userid === $userId) {
            return ApiResponse::error('The domain owner cannot be removed from the domain', null, 409);
        }

        $deleted = DomainName::query()->where('domainid', $domainId)
            ->where('userid', $userId)->delete();

        return $deleted
            ? ApiResponse::success(['domain_id' => $domainId, 'user_id' => $userId], 'Member removed')
            : ApiResponse::error('Membership not found', null, 404);
    }

    private function canManage(DomainManager $domain): bool
    {
        $user = request()->user();

        return $user instanceof User && (
            $user->isAdmin() || (int) $domain->userid === (int) $user->id
        );
    }
}
