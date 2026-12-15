<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\WsPusher;
use GatewayClient\Gateway;
use PHPUnit\Framework\TestCase;

final class WsPusherTest extends TestCase
{
    public function test_constructor_configures_the_gateway_register_address(): void
    {
        new WsPusher();

        self::assertSame('127.0.0.1:1238', Gateway::$registerAddress);
    }
}
