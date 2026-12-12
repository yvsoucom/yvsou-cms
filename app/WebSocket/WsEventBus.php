<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\WebSocket;

final class WsEventBus
{
    /** @var array<string, list<callable>> */
    protected static array $listeners = [];

    public static function on(string $event, callable $callback): void
    {
        if ($event === '' || strlen($event) > 128) {
            throw new \InvalidArgumentException('Event names must contain between 1 and 128 characters.');
        }

        self::$listeners[$event] ??= [];
        self::$listeners[$event][] = $callback;
    }

    public static function dispatch(string $event, mixed ...$args): bool
    {
        if (!isset(self::$listeners[$event])) {
            return false;
        }

        $dispatched = false;
        foreach (self::$listeners[$event] as $listener) {
            try {
                $listener(...$args);
                $dispatched = true;
            } catch (\Throwable $exception) {
                error_log("WsEventBus listener error for event '{$event}': " . get_class($exception));
            }
        }

        return $dispatched;
    }
}
