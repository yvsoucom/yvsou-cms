<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainMsgCenter;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $notifications = DomainMsgCenter::query()
            ->where('to_userid', $userId)
            ->where('cast_type', 0)
            ->where('msg_handled', 0)
            ->orderByDesc('dtime')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success($notifications, 'Unread notifications fetched');
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = DomainMsgCenter::query()
            ->where('to_userid', (int) $request->user()->id)
            ->where('cast_type', 0)
            ->where('msg_handled', 0)
            ->count();

        return ApiResponse::success(['unread_count' => $count], 'Unread notification count fetched');
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = DomainMsgCenter::query()
            ->where('msgid', $id)
            ->where('to_userid', (int) $request->user()->id)
            ->where('cast_type', 0)
            ->first();

        if (!$notification) {
            return ApiResponse::error('Notification not found', null, 404);
        }

        $notification->msg_handled = 1;
        $notification->save();

        return ApiResponse::success(['id' => $id], 'Notification marked as read');
    }
}
