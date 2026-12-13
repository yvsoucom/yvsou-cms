<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDemoTaskRequest;
use App\Http\Requests\Api\V1\UpdateDemoTaskRequest;
use App\Models\DemoTask;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DemoTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending,in_progress,completed'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DemoTask::query()->orderByDesc('created_at')->orderByDesc('id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $tasks = $query->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($tasks, 'Demo tasks fetched');
    }

    public function store(StoreDemoTaskRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $payload['status'] ??= 'pending';
        $payload['created_by'] = $request->user()?->id;

        $task = DemoTask::query()->create($payload);

        return ApiResponse::success($task, 'Demo task created', 201);
    }

    public function show(int $id): JsonResponse
    {
        $task = DemoTask::query()->find($id);

        if ($task === null) {
            return ApiResponse::error('Demo task not found', ['id' => $id], 404);
        }

        return ApiResponse::success($task, 'Demo task fetched');
    }

    public function update(UpdateDemoTaskRequest $request, int $id): JsonResponse
    {
        $task = DemoTask::query()->find($id);

        if ($task === null) {
            return ApiResponse::error('Demo task not found', ['id' => $id], 404);
        }

        $payload = $request->validated();

        if ($payload === []) {
            return ApiResponse::error('At least one field must be provided', null, 422);
        }

        $task->fill($payload);
        $task->save();

        return ApiResponse::success($task->fresh(), 'Demo task updated');
    }

    public function destroy(int $id): JsonResponse
    {
        $task = DemoTask::query()->find($id);

        if ($task === null) {
            return ApiResponse::error('Demo task not found', ['id' => $id], 404);
        }

        $task->delete();

        return ApiResponse::success(['id' => $id], 'Demo task deleted');
    }
}
