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
use Illuminate\Support\Facades\RateLimiter;

final class ThrottleApiFileUploads
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): mixed
    {
        $identity = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $key = 'api-file-uploads:' . (string) $identity;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return ApiResponse::error('Too many file uploads. Try again later.', null, 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return $next($request);
    }
}
