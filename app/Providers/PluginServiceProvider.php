<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Plugin code is never bootstrapped inside the Core PHP process.
 *
 * Plugins are independent applications. Core does not discover plugin
 * instances or communicate with plugin runtimes.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Plugin code and runtime metadata remain outside Core.
    }
}
