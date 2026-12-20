<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Providers;

use App\Services\Plugins\PluginCoreOperationRegistry;
use Illuminate\Support\ServiceProvider;

final class PluginCoreAccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginCoreOperationRegistry::class);
    }

    public function boot(PluginCoreOperationRegistry $operations): void
    {
        // Safe, minimal identity read. It exposes only the signed-in user's
        // public identity fields; it does not permit arbitrary user lookups.
        $operations->registerRead('identity.current_user', static function (array $input, $actor): ?array {
            if (!$actor) {
                return null;
            }

            return [
                'id' => $actor->getAuthIdentifier(),
                'name' => $actor->name,
                'alias_name' => $actor->alias_name,
            ];
        });
    }
}
