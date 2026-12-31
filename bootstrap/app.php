<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\PreventReinstall;
use App\Http\Middleware\EnsureGroupManager;
use App\Http\Middleware\ThrottleApiFileUploads;
use App\Http\Middleware\RestrictDeploymentMode;




$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        api: __DIR__.'/../routes/api_v1.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Session and cookie middleware are already part of Laravel's web
        // middleware group. Keep locale handling there so it runs after the
        // session has started, without starting a second session globally.
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            RestrictDeploymentMode::class,
        ]);

        $middleware->api(append: [
            RestrictDeploymentMode::class,
        ]);

        // Route middleware (used by name in routes)
    
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'prevent.reinstall' => PreventReinstall::class,
            'scope' => \App\Http\Middleware\CheckScope::class,
            'optional-api' => \App\Http\Middleware\OptionalApiTokenMiddleware::class,
            'group.manager' => EnsureGroupManager::class,
            'api.file-uploads' => ThrottleApiFileUploads::class,
            'plugin.signature' => \\App\\Http\\Middleware\\PluginRequestAuthentication::class,
            'plugin.bearer' => \\App\\Http\\Middleware\\PluginBearerMiddleware::class,
            'plugin.scope' => \\App\\Http\\Middleware\\CheckPluginScope::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Attach the audit request ID to framework-rendered API error responses too.
        $exceptions->respond(function ($response) {
            $requestId = request()->attributes->get('api_request_id');
            if (is_string($requestId) && $requestId !== '') {
                $response->headers->set('X-Request-Id', $requestId);
            }

            return $response;
        });
    })->create();
// 👇 Register route middleware alias
app()->booted(function () {
    // AppServiceProvider.php

    config(['app.pro' => file_exists(base_path('pro.version'))]);
});


return $app;