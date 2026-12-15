<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use App\Helpers\WebSocket;
use App\WebSocket\WsEventBus;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class WebSocketTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new ReflectionProperty(WsEventBus::class, 'listeners'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(WsEventBus::class, 'listeners'))->setValue(null, []);
        parent::tearDown();
    }

    public function test_invalid_user_ids_are_rejected_without_dispatching(): void
    {
        self::assertFalse(WebSocket::send(0, ['type' => 'test']));
        self::assertFalse(WebSocket::send(-1, ['type' => 'test']));
    }

    public function test_send_returns_false_when_no_listener_handles_the_user_event(): void
    {
        self::assertFalse(WebSocket::send(10, ['type' => 'notice']));
    }

    public function test_send_dispatches_the_user_id_and_payload_to_registered_listeners(): void
    {
        $received = [];
        WsEventBus::on('user.direct', static function (int $userId, array $payload) use (&$received): void {
            $received = [$userId, $payload];
        });

        $payload = ['type' => 'comment.reply', 'data' => ['comment_id' => 5]];

        self::assertTrue(WebSocket::send(10, $payload));
        self::assertSame([10, $payload], $received);
    }
}
