<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Providers;

use App\Security\PluginCredentialFileStore;
use App\Services\PluginCredentialService;
use App\Services\PluginDelegationService;
use App\Services\PluginFilterManager;
use App\Services\PluginRegistrationFileStore;
use App\Services\PluginRegistrationService;
use App\Services\PluginServiceGateway;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use Illuminate\Support\ServiceProvider;

final class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginRegistrationFileStore::class, fn () => new PluginRegistrationFileStore(config('plugins.registration_path')));
        $this->app->singleton(PluginRegistrationService::class);
        $this->app->singleton(PluginCredentialFileStore::class);
        $this->app->singleton(PluginCredentialService::class);
        $this->app->singleton(PluginDelegationService::class);
        $this->app->singleton(PluginServiceGatewayContract::class, PluginServiceGateway::class);
        $this->app->singleton(PluginShortcodeManager::class);
        $this->app->singleton(PluginFilterManager::class);
    }
}
