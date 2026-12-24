<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Providers;
use App\Services\PluginFilterManager;
use App\Services\PluginServiceGateway;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use Illuminate\Support\ServiceProvider;

/** Registers REST integration only; never loads plugin PHP or manages plugin processes. */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginServiceGatewayContract::class, PluginServiceGateway::class);
        $this->app->singleton(PluginShortcodeManager::class);
        $this->app->singleton(PluginFilterManager::class);
    }
}
