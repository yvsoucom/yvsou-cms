<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\Footer;
use Tests\TestCase;

final class FooterTest extends TestCase
{
    public function test_it_renders_the_footer_component_view(): void
    {
        $view = (new Footer())->render();

        self::assertSame('components.footer', $view->getName());
    }

    public function test_rendered_footer_contains_the_site_navigation_and_branding(): void
    {
        $html = (new Footer())->render()->render();

        self::assertStringContainsString(route('about'), $html);
        self::assertStringContainsString(route('contact'), $html);
        self::assertStringContainsString(route('terms'), $html);
        self::assertStringContainsString(route('privacy'), $html);
        self::assertStringContainsString('Powered by', $html);
        self::assertStringContainsString('yvsou-cms', $html);
    }
}
