<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Services\Plugins;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Core-mediated schema operations limited to the current plugin namespace.
 */
final class PluginSchema
{
    private PluginStorage $storage;

    public function __construct(PluginStorage $storage)
    {
        $this->storage = $storage;
    }

    public function create(string $table, Closure $definition): void
    {
        Schema::create($this->storage->tableName($table), function (Blueprint $blueprint) use ($definition): void {
            $definition($blueprint);
        });
    }

    public function dropIfExists(string $table): void
    {
        Schema::dropIfExists($this->storage->tableName($table));
    }

    public function hasTable(string $table): bool
    {
        return Schema::hasTable($this->storage->tableName($table));
    }
}
