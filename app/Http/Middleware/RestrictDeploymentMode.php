<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictDeploymentMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = config('cms.deployment_mode', 'both');

        if ($request->is('api/*')) {
            abort_if($mode === 'web', 404);
        } elseif ($mode === 'headless') {
            // Keep the installer available for first setup and recovery.
            abort_unless($request->is('install', 'install/*'), 404);
        }

        return $next($request);
    }
}
