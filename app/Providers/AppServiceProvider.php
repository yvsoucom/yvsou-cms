<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace App\Providers;

use App\Http\Middleware;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\App;
use App\Services\ConstantService;
use App\Services\LocaleService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use App\Models\MailSetting;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', function ($user) {
            return $user->role === 'admin'; // or $user->is_admin, etc.
        });

        // Resolve a delegated API scope through the same resource policies used by Core.
        // If the resource model or policy is absent, authorization fails closed.
        Gate::define('plugin.api', function ($user, string $plugin, string $operation, string $resource) {
            if (!preg_match('/\\A[a-z][a-z0-9_-]{1,63}\\z/D', $plugin)
                || !preg_match('/\\A[a-z][a-z0-9._-]{0,95}\\z/D', $operation)
                || !preg_match('~\\Aapi:(GET|POST|PUT|PATCH|DELETE):/api/v1/([a-z-]+)(?:/([0-9]+))?~D', $resource, $parts)) {
                return false;
            }
            $models = [
                'posts' => \\App\\Models\\Post::class,
                'comments' => \\App\\Models\\Comment::class,
                'domains' => \\App\\Models\\Domain::class,
                'users' => \\App\\Models\\User::class,
                'bookings' => \\App\\Models\\Booking::class,
                'messages' => \\App\\Models\\Message::class,
            ];
            $modelClass = $models[$parts[2]] ?? null;
            if (!is_string($modelClass) || !class_exists($modelClass)) return false;
            $httpMethod = $parts[1];
            if ((str_ends_with($operation, '.read') && $httpMethod !== 'GET')
                || (str_ends_with($operation, '.write') && $httpMethod === 'GET')
                || (!str_ends_with($operation, '.read') && !str_ends_with($operation, '.write'))) return false;
            $scopeResource = explode('.', $operation, 2)[0];
            if ($scopeResource !== $parts[2]) return false;
            $id = $parts[3] ?? null;
            $ability = match ($httpMethod) {
                'GET' => $id === null ? 'viewAny' : 'view',
                'POST' => 'create',
                'PUT', 'PATCH' => 'update',
                'DELETE' => 'delete',
                default => null,
            };
            if ($ability === null) return false;
            if ($id === null) {
                return $ability === 'viewAny'
                    ? Gate::forUser($user)->allows($ability, [$modelClass])
                    : Gate::forUser($user)->allows($ability, [$modelClass]);
            }
            $model = $modelClass::query()->find($id);
            return $model !== null && Gate::forUser($user)->allows($ability, [$model]);
        });

        try {
            if (Schema::hasTable('mail_settings')) {
                $settings = MailSetting::getSettings();
                $mailOverrides = [];

                foreach ([
                    'host' => 'mail.mailers.smtp.host',
                    'port' => 'mail.mailers.smtp.port',
                    'encryption' => 'mail.mailers.smtp.encryption',
                    'username' => 'mail.mailers.smtp.username',
                    'password' => 'mail.mailers.smtp.password',
                    'from_address' => 'mail.from.address',
                    'from_name' => 'mail.from.name',
                ] as $settingKey => $configKey) {
                    if (isset($settings[$settingKey]) && $settings[$settingKey] !== '') {
                        $mailOverrides[$configKey] = $settings[$settingKey];
                    }
                }

                if ($mailOverrides !== []) {
                    config($mailOverrides);
                }
            } else {
                logger('mail_settings table does not exist.');
            }
        } catch (\Throwable $e) {
            logger()->error('Error loading mail settings.', ['exception_class' => $e::class]);
        }

        if (app()->runningInConsole() && basename($_SERVER['PHP_SELF']) === 'generate_migrations_from_models.php') {
            return;
        }

        ConstantService::$adminHasAllRights = config('yvsou_config.ADMINHASRIGHTS') ?? false;
        View::composer('*', function ($view) {
            $localeService = app(LocaleService::class);
            $view->with('getlangSet', $localeService->getlangSet(config('yvsou_config.LANGUAGESET')));
        });

        try {
            /*
            if (Schema::hasTable('shortcodes')) {
                $shortcodes = \App\Models\Shortcode::all();
                $shortcodeManager = new \App\Services\ShortcodeManager();
                app()->instance('shortcode', $shortcodeManager);
            } else {
                logger('shortcodes table does not exist.');
            }*/
        } catch (\Throwable $e) {
            logger()->error('Error loading shortcode services.', ['exception_class' => $e::class]);
        }
    }
}
