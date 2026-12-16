<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\Header;
use Tests\TestCase;

final class HeaderTest extends TestCase
{
    public function test_it_renders_the_header_component_view(): void
    {
        self::assertSame('components.header', (new Header())->render()->getName());
    }

    public function test_guest_header_contains_site_navigation_and_mobile_menu_controls(): void
    {
        view()->share('getlangSet', ['en' => 'English', 'zh' => '简体中文']);

        $html = (new Header())->render()->render();

        self::assertStringContainsString(route('home'), $html);
        self::assertStringContainsString(route('help.about'), $html);
        self::assertStringContainsString(route('help.menu'), $html);
        self::assertStringContainsString(route('login'), $html);
        self::assertStringContainsString(route('message.index'), $html);
        self::assertStringContainsString('id="mobile-navigation"', $html);
        self::assertStringContainsString('id="mobile-primary-navigation"', $html);
        self::assertStringContainsString('aria-controls="mobile-primary-navigation"', $html);
        self::assertStringContainsString('English', $html);
    }
}
