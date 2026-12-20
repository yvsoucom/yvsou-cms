<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Providers;

use App\Services\Plugins\LoopbackPluginHealthChecker;
use App\Services\Plugins\PluginHealthChecker;
use App\Services\Plugins\PluginRuntimeDriver;
use App\Services\Plugins\SystemdPluginRuntimeDriver;
use Illuminate\Support\ServiceProvider;

final class PluginRuntimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('plugin_runtime.php'), 'plugin_runtime');
        $this->app->bind(PluginRuntimeDriver::class, SystemdPluginRuntimeDriver::class);
        $this->app->bind(PluginHealthChecker::class, LoopbackPluginHealthChecker::class);
    }
}
