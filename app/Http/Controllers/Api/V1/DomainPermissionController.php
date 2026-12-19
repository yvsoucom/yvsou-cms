<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DomainGrantService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DomainPermissionController extends Controller
{
    public function index(Request $request, string $domainId): JsonResponse
    {
        $result = app(DomainGrantService::class)->list($request->user(), $domainId);

        if ($result['outcome'] === 'domain_not_found') {
            return ApiResponse::error('Domain not found', null, 404);
        }
        if ($result['outcome'] === 'forbidden') {
            return ApiResponse::error('Forbidden', null, 403);
        }

        return ApiResponse::success([
            'users' => $result['users'],
            'groups' => $result['groups'],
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

        $result = app(DomainGrantService::class)->create(
            $request->user(),
            $domainId,
            $payload['type'],
            isset($payload['user_id']) ? (int) $payload['user_id'] : null,
            isset($payload['group_id']) ? (string) $payload['group_id'] : null,
        );

        return match ($result['outcome']) {
            'domain_not_found' => ApiResponse::error('Domain not found', null, 404),
            'forbidden' => ApiResponse::error('Forbidden', null, 403),
            'grant_target_not_found' => ApiResponse::error('Grant target domain not found', null, 422),
            'invalid_grant' => ApiResponse::error('Invalid domain grant', null, 422),
            default => ApiResponse::success([
                'domain_id' => $domainId,
                'type' => $payload['type'],
                'grant' => $payload['type'] === 'user'
                    ? ['user_id' => (int) $payload['user_id']]
                    : ['group_id' => $payload['group_id']],
            ], 'Domain grant saved', 201),
        };
    }

    public function destroy(Request $request, string $domainId, string $type, int $grantId): JsonResponse
    {
        $result = app(DomainGrantService::class)->delete($request->user(), $domainId, $type, $grantId);

        return match ($result['outcome']) {
            'domain_not_found' => ApiResponse::error('Domain not found', null, 404),
            'forbidden' => ApiResponse::error('Forbidden', null, 403),
            'invalid_grant_type' => ApiResponse::error('Grant type must be user or group', null, 422),
            'grant_not_found' => ApiResponse::error('Grant not found', null, 404),
            default => ApiResponse::success(['id' => $grantId], 'Domain grant deleted'),
        };
    }
}
