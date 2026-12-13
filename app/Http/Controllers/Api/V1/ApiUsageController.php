<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiUsageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (!($request->user() instanceof User) || !$request->user()->isAdmin()) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $filters = $request->validate([
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'status_code' => ['sometimes', 'integer', 'between:100,599'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('api_request_logs')
            ->select([
                'id', 'request_id', 'user_id', 'method', 'route',
                'status_code', 'ip', 'user_agent', 'duration_ms', 'created_at',
            ])
            ->orderByDesc('id');

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (isset($filters['status_code'])) {
            $query->where('status_code', $filters['status_code']);
        }
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'].' 23:59:59');
        }

        return ApiResponse::success(
            $query->simplePaginate((int) ($filters['per_page'] ?? 50)),
            'API usage logs fetched'
        );
    }
}
