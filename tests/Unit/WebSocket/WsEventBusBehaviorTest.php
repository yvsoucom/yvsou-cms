<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Unit\WebSocket;

use App\WebSocket\WsEventBus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class WsEventBusBehaviorTest extends TestCase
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

    #[Test]
    public function it_dispatches_payloads_to_registered_listeners(): void
    {
        $received = null;
        WsEventBus::on('user.direct', static function (int $userId, array $payload) use (&$received): void {
            $received = [$userId, $payload];
        });

        self::assertTrue(WsEventBus::dispatch('user.direct', 42, ['text' => 'hello']));
        self::assertSame([42, ['text' => 'hello']], $received);
    }

    #[Test]
    public function it_returns_false_when_no_listener_is_registered(): void
    {
        self::assertFalse(WsEventBus::dispatch('missing.event'));
    }

    #[Test]
    public function one_failing_listener_does_not_prevent_other_listeners(): void
    {
        $called = false;
        WsEventBus::on('event', static function (): void {
            throw new \RuntimeException('private failure details');
        });
        WsEventBus::on('event', static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue(WsEventBus::dispatch('event'));
        self::assertTrue($called);
    }
}
