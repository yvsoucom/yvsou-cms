<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Third-party plugin code must never execute in the Core PHP process.
 *
 * Plugin enabled flags are catalog metadata only. A future runtime supervisor
 * will start independent plugin processes and expose reviewed REST contracts.
 * Until that lifecycle is implemented, Core deliberately discovers and loads
 * no plugin providers, routes, views, filters, shortcodes, or migrations.
 */
final class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Intentionally empty: no dynamic plugin PHP loading in Core.
    }

    public function boot(): void
    {
        // Intentionally empty. Do not add loadRoutesFrom(), loadViewsFrom(),
        // loadMigrationsFrom(), require_once, or dynamic provider discovery.
    }
}
