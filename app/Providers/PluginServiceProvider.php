<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Providers;

use App\Services\PluginFilterManager;
use App\Services\PluginServiceGateway;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use App\Services\PluginSupervisorManager;
use App\Services\PluginRegistrationService;
use Illuminate\Support\ServiceProvider;

/** Registers Core-owned plugin lifecycle authority and REST integration services. */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginSupervisorManager::class);
        $this->app->singleton(PluginRegistrationFileStore::class, fn () => new PluginRegistrationFileStore(config('plugins.registration_path')));\n        $this->app->singleton(PluginRegistrationService::class);
        $this->app->singleton(PluginServiceGatewayContract::class, PluginServiceGateway::class);
        $this->app->singleton(PluginShortcodeManager::class);
        $this->app->singleton(PluginFilterManager::class);
    }
}
