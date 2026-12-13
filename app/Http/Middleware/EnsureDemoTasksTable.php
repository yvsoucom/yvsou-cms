<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

class EnsureDemoTasksTable
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            if (!Schema::hasTable('demo_tasks')) {
                return ApiResponse::error(
                    'Demo API is unavailable until the CMS database installation has completed.',
                    null,
                    503
                );
            }
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error(
                'Demo API is unavailable until the CMS database installation has completed.',
                null,
                503
            );
        }

        return $next($request);
    }
}
