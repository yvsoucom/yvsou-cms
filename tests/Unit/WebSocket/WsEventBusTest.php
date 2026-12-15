<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\WebSocket;

use App\WebSocket\WsEventBus;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class WsEventBusTest extends TestCase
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

    public function test_it_rejects_empty_event_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WsEventBus::on('', static fn () => null);
    }

    public function test_it_rejects_event_names_longer_than_128_characters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WsEventBus::on(str_repeat('x', 129), static fn () => null);
    }

    public function test_it_dispatches_to_all_registered_listeners_in_registration_order(): void
    {
        $received = [];
        WsEventBus::on('ordered', static function () use (&$received): void {
            $received[] = 'first';
        });
        WsEventBus::on('ordered', static function () use (&$received): void {
            $received[] = 'second';
        });

        self::assertTrue(WsEventBus::dispatch('ordered'));
        self::assertSame(['first', 'second'], $received);
    }
}
