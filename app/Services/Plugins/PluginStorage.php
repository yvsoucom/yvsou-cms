<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Services\Plugins;

use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Plugin namespace storage for trusted extensions; not a PHP sandbox.
 */
final class PluginStorage
{
    private string $prefix;

    public function __construct(string $pluginName)
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $pluginName)) {
            throw new InvalidArgumentException('Invalid plugin identity.');
        }
        $this->prefix = strtolower(str_replace('-', '_', $pluginName)) . '_';
    }

    public function table(string $table): PluginTable
    {
        return new PluginTable(DB::table($this->tableName($table)));
    }

    public function tableName(string $table): string
    {
        if (!preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,62}\z/D', $table)
            || str_starts_with(strtolower($table), $this->prefix)) {
            throw new InvalidArgumentException('Use an unprefixed plugin-owned table name.');
        }
        return $this->prefix . $table;
    }

    public function transaction(Closure $callback): mixed
    {
        // Do not expose Laravel's Connection argument to plugin callbacks.
        return DB::transaction(static fn () => $callback());
    }
}
