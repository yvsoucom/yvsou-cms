<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Lang;

use Tests\TestCase;

final class LangControllerTest extends TestCase
{
    public function test_supported_locale_is_applied_and_redirects_back(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh', 'fr']]);
        app()->setLocale('en');

        $this->from('/about')
            ->get(route('lang.setLang', ['locale' => 'zh']))
            ->assertRedirect('/about')
            ->assertCookie('locale', 'zh');

        self::assertSame('zh', app()->getLocale());
    }

    public function test_unsupported_locale_does_not_change_the_current_locale(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        app()->setLocale('en');

        $this->from('/about')
            ->get(route('lang.setLang', ['locale' => 'unsupported-locale']))
            ->assertRedirect('/about');

        self::assertSame('en', app()->getLocale());
    }
}
