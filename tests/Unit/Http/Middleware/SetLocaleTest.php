<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Tests\TestCase;

final class SetLocaleTest extends TestCase
{
    public function test_session_locale_takes_precedence_over_cookie_locale(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        $request = Request::create('/');
        $request->cookies->set('locale', 'en');
        $request->setLaravelSession($this->app['session']->driver());
        $request->session()->put('locale', 'zh');

        app(SetLocale::class)->handle($request, static fn () => response('ok'));

        self::assertSame('zh', app()->getLocale());
    }

    public function test_unsupported_locale_falls_back_to_supported_english(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        $request = Request::create('/');
        $request->cookies->set('locale', 'not-supported');

        app(SetLocale::class)->handle($request, static fn () => response('ok'));

        self::assertSame('en', app()->getLocale());
    }

    public function test_invalid_language_configuration_uses_safe_english_fallback(): void
    {
        config(['yvsou_config.LANGUAGESET' => 'invalid']);
        $request = Request::create('/');

        app(SetLocale::class)->handle($request, static fn () => response('ok'));

        self::assertSame('en', app()->getLocale());
    }
}
