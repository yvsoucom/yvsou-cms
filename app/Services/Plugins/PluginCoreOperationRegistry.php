<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Services\Plugins;

use Closure;
use LogicException;

/**
 * Core-owned registry of the only operations plugins may request.
 * Only Core providers should register handlers.
 */
final class PluginCoreOperationRegistry
{
    /** @var array<string, Closure> */
    private array $readHandlers = [];

    /** @var array<string, Closure> */
    private array $writeHandlers = [];

    public function registerRead(string $operation, Closure $handler): void
    {
        $this->register($this->readHandlers, $operation, $handler);
    }

    public function registerWrite(string $operation, Closure $handler): void
    {
        $this->register($this->writeHandlers, $operation, $handler);
    }

    public function execute(string $plugin, string $mode, string $operation, array $input): mixed
    {
        $handlers = $mode === 'read' ? $this->readHandlers : ($mode === 'write' ? $this->writeHandlers : []);
        $handler = $handlers[$operation] ?? null;

        if (!$handler) {
            throw new LogicException('The requested Core operation is not registered.');
        }

        $grants = (array) config("plugin_access.grants.{$plugin}.{$mode}", []);
        if (!in_array($operation, $grants, true)) {
            throw new LogicException('This plugin has not been granted the requested Core operation.');
        }

        return $handler($input, auth()->user(), $plugin);
    }

    private function register(array &$handlers, string $operation, Closure $handler): void
    {
        if (!preg_match('/\A[a-z][a-z0-9_.-]{2,95}\z/D', $operation)) {
            throw new LogicException('Invalid Core operation identifier.');
        }
        if (isset($handlers[$operation])) {
            throw new LogicException("Core operation [{$operation}] is already registered.");
        }
        $handlers[$operation] = $handler;
    }
}
