<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\WebSocket;

final class WsNetworkPolicy
{
    public static function isLoopback(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $packed = ip2long($host);

            return $packed !== false && (($packed & 0xff000000) === 0x7f000000);
        }

        return $host === '::1';
    }
}
