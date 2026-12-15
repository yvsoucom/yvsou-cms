<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Helpers\WebSocket;
use App\Models\DomainMsgCenter;

final class MessageService
{
    public static function send(int $fromUserId, int $toUserId, string $type, array $data): void
    {
        $payload = [
            'type' => $type,
            'data' => $data,
        ];

        if (WebSocket::send($toUserId, $payload)) {
            return;
        }

        $locale = app()->getLocale();
        $languageId = ConstantService::LANGUAGE_CONFIG[$locale]['id'] ?? 30;

        DomainMsgCenter::query()->create([
            'msg_content' => json_encode($payload, JSON_THROW_ON_ERROR),
            'from_userid' => $fromUserId,
            'to_userid' => $toUserId,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => $languageId,
            'dtime' => now(),
        ]);
    }

    public static function fetchUnread(int $userId)
    {
        return DomainMsgCenter::query()
            ->where('to_userid', $userId)
            ->where('msg_handled', 0)
            ->orderBy('dtime')
            ->get();
    }

    public static function markAsRead(int $messageId): void
    {
        DomainMsgCenter::query()
            ->where('msgid', $messageId)
            ->update(['msg_handled' => 1]);
    }
}
