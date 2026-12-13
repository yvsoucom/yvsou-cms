<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\WebSocket;

use App\WebSocket\WsNetworkPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WsNetworkPolicyTest extends TestCase
{
    #[Test]
    public function it_accepts_only_loopback_ip_addresses(): void
    {
        self::assertTrue(WsNetworkPolicy::isLoopback('127.0.0.1'));
        self::assertTrue(WsNetworkPolicy::isLoopback('127.12.34.56'));
        self::assertTrue(WsNetworkPolicy::isLoopback('::1'));
        self::assertFalse(WsNetworkPolicy::isLoopback('0.0.0.0'));
        self::assertFalse(WsNetworkPolicy::isLoopback('192.168.1.10'));
        self::assertFalse(WsNetworkPolicy::isLoopback('localhost'));
    }
}
