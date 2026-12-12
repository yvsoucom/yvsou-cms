<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Helpers;

use App\WebSocket\WsEventBus;

final class WebSocket
{
    /**
     * Dispatch a user-targeted event to in-process listeners.
     *
     * This method intentionally does not write unauthenticated bytes to a
     * public TCP/WebSocket port. Cross-process delivery must use an
     * authenticated message transport.
     */
    public static function send(int $toUserId, array $payload): bool
    {
        if ($toUserId < 1) {
            return false;
        }

        return WsEventBus::dispatch('user.direct', $toUserId, $payload);
    }
}
