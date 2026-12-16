<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainGrantGroup;
use App\Models\DomainGrantUser;
use App\Models\DomainManager;
use App\Models\User;
use App\Services\DomainService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DomainPermissionController extends Controller
{
    public function index(string $domainId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)
            ->where('m_type', 'c')->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        return ApiResponse::success([
            'users' => DomainGrantUser::query()->where('domainid', $domainId)->get(),
            'groups' => DomainGrantGroup::query()->where('domainid', $domainId)->get(),
        ], 'Domain grants fetched');
    }

    public function store(Request $request, string $domainId): JsonResponse
    {
        $payload = $request->validate([
            'type' => ['required', 'in:user,group'],
            'user_id' => ['required_if:type,user', 'nullable', 'integer', 'exists:users,id'],
            'group_id' => [
                'required_if:type,group',
                'nullable',
                'string',
                'max:600',
                'regex:/^[0-9]+(?:\\.[0-9]+)*$/',
                'exists:domain_managers,domainid,m_type,c,bTrash,0',
            ],
        ]);

        return DB::transaction(function () use ($request, $domainId, $payload): JsonResponse {
            // A parent-row lock serializes grant creation for this domain,
            // preventing concurrent check-then-insert requests from duplicating grants.
            $domain = DomainManager::query()->where('domainid', $domainId)
                ->where('m_type', 'c')->where('bTrash', false)
                ->lockForUpdate()->first();

            if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
                return ApiResponse::error('Domain not found', null, 404);
            }
            if (!$this->canManage($domain)) {
                return ApiResponse::error('Forbidden', null, 403);
            }

            if ($payload['type'] === 'group'
                && !(new DomainService())->isActiveDomainPath((string) $payload['group_id'])) {
                return ApiResponse::error('Grant target domain not found', null, 422);
            }

            if ($payload['type'] === 'user') {
                DomainGrantUser::query()->firstOrCreate([
                    'domainid' => $domainId,
                    'userid' => (int) $payload['user_id'],
                ]);
            } else {
                DomainGrantGroup::query()->firstOrCreate([
                    'domainid' => $domainId,
                    'grant_domain' => $payload['group_id'],
                ]);
            }

            return ApiResponse::success([
                'domain_id' => $domainId,
                'type' => $payload['type'],
                'grant' => $payload['type'] === 'user'
                    ? ['user_id' => (int) $payload['user_id']]
                    : ['group_id' => $payload['group_id']],
            ], 'Domain grant saved', 201);
        });
    }

    public function destroy(string $domainId, string $type, int $grantId): JsonResponse
    {
        $domain = DomainManager::query()->where('domainid', $domainId)
            ->where('m_type', 'c')->where('bTrash', false)->first();
        if (!$domain || !(new DomainService())->isActiveDomainPath($domainId)) {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if (!$this->canManage($domain)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $table = match ($type) {
            'user' => 'domain_grant_users',
            'group' => 'domain_grant_groups',
            default => null,
        };
        if ($table === null) {
            return ApiResponse::error('Grant type must be user or group', null, 422);
        }

        $deleted = DB::table($table)->where('id', $grantId)
            ->where('domainid', $domainId)->delete();

        return $deleted
            ? ApiResponse::success(['id' => $grantId], 'Domain grant deleted')
            : ApiResponse::error('Grant not found', null, 404);
    }

    private function canManage(DomainManager $domain): bool
    {
        $user = request()->user();

        return $user instanceof User && (
            $user->isAdmin() || (int) $domain->userid === (int) $user->id
        );
    }
}
