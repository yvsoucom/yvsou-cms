<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SetLocaleSecurityTest extends TestCase
{
    #[Test]
    public function unsupported_cookie_locale_is_replaced_with_a_safe_default(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        $request = Request::create('/');
        $request->cookies->set('locale', '../../config');

        app(SetLocale::class)->handle($request, static fn () => response('ok'));

        self::assertSame('en', app()->getLocale());
    }

    #[Test]
    public function supported_cookie_locale_is_applied(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        $request = Request::create('/');
        $request->cookies->set('locale', 'zh');

        app(SetLocale::class)->handle($request, static fn () => response('ok'));

        self::assertSame('zh', app()->getLocale());
    }
}
