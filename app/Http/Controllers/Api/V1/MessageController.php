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
use App\Models\User;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $messages = DomainMsgCenter::query()
            ->where(function ($query) use ($userId): void {
                $query->where('to_userid', $userId)
                    ->orWhere('from_userid', $userId);
            })
            ->where('cast_type', 0)
            ->orderByDesc('dtime')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success($messages, 'Messages fetched');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $message = DomainMsgCenter::query()->where('msgid', $id)
            ->where('cast_type', 0)
            ->where(function ($query) use ($userId): void {
                $query->where('to_userid', $userId)->orWhere('from_userid', $userId);
            })->first();

        return $message
            ? ApiResponse::success($message, 'Message fetched')
            : ApiResponse::error('Message not found', null, 404);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'to_userid' => ['required', 'integer', 'exists:users,id'],
            'message' => ['required', 'string', 'max:60000'],
            'lang' => ['sometimes', 'integer', 'min:0'],
        ]);

        $senderId = (int) $request->user()->id;
        $recipientId = (int) $payload['to_userid'];
        if ($senderId === $recipientId) {
            return ApiResponse::error('You cannot send a message to yourself', null, 422);
        }

        $message = DomainMsgCenter::query()->create([
            'msg_content' => $payload['message'],
            'from_userid' => $senderId,
            'to_userid' => $recipientId,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => (int) ($payload['lang'] ?? 0),
            'dtime' => now(),
        ]);

        return ApiResponse::success($message, 'Message sent', 201);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $message = DomainMsgCenter::query()->where('msgid', $id)
            ->where('to_userid', (int) $request->user()->id)
            ->where('cast_type', 0)->first();

        if (!$message) {
            return ApiResponse::error('Message not found', null, 404);
        }

        $message->msg_handled = 1;
        $message->save();

        return ApiResponse::success($message->fresh(), 'Message marked as read');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $message = DomainMsgCenter::query()->where('msgid', $id)
            ->where('from_userid', (int) $request->user()->id)
            ->where('cast_type', 0)->first();

        if (!$message && !$request->user()->isAdmin()) {
            return ApiResponse::error('Message not found', null, 404);
        }
        if (!$message) {
            $message = DomainMsgCenter::query()->where('msgid', $id)
                ->where('cast_type', 0)->first();
        }
        if (!$message) {
            return ApiResponse::error('Message not found', null, 404);
        }

        $message->delete();

        return ApiResponse::success(['id' => $id], 'Message deleted');
    }
}
