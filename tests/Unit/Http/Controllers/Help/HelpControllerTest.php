<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Help;

use Tests\TestCase;

final class HelpControllerTest extends TestCase
{
    public function test_about_page_renders_markdown_content_in_the_help_view(): void
    {
        $response = $this->get(route('help.about'));

        $response->assertOk();
        $response->assertViewIs('help.about');
        $response->assertViewHas('aboutMdHtml');
        $response->assertSee('<main', false);
    }

    public function test_menu_page_renders_markdown_content_in_the_help_view(): void
    {
        $response = $this->get(route('help.menu'));

        $response->assertOk();
        $response->assertViewIs('help.menu');
        $response->assertViewHas('menuHtml');
        $response->assertSee('<main', false);
    }

    public function test_help_search_route_is_registered(): void
    {
        $this->assertSame('help.search', app('router')->getRoutes()->getByName('help.search')?->getName());
    }
}
