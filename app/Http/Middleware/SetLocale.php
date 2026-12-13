<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = config('yvsou_config.LANGUAGESET', ['en', 'zh', 'ja', 'fr']);
        if (!is_array($supportedLocales)) {
            $supportedLocales = [];
        }

        $supportedLocales = array_values(array_filter(
            $supportedLocales,
            static fn ($locale): bool => is_string($locale)
                && preg_match('/\A[a-z]{2}(?:-[A-Za-z0-9]{2,8})?\z/D', $locale) === 1
        ));

        if ($supportedLocales === []) {
            $supportedLocales = ['en'];
        }

        $defaultLocale = in_array('en', $supportedLocales, true)
            ? 'en'
            : (string) config('app.locale', $supportedLocales[0]);
        if (!in_array($defaultLocale, $supportedLocales, true)) {
            $defaultLocale = in_array('en', $supportedLocales, true)
                ? 'en'
                : $supportedLocales[0];
        }

        $locale = session('locale')
            ?? $request->cookie('locale')
            ?? $defaultLocale;

        if (!is_string($locale) || !in_array($locale, $supportedLocales, true)) {
            $locale = $defaultLocale;
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
