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

    public function test_help_search_returns_matching_documents_for_the_current_locale(): void
    {
        $this->get(route('help.search', ['q' => 'Top Header Menu']))
            ->assertOk()
            ->assertViewIs('help.search')
            ->assertViewHas('query', 'Top Header Menu')
            ->assertViewHas('results', function ($results): bool {
                return collect($results)->contains(fn (array $result): bool => $result['title'] === 'Menu');
            })
            ->assertSee('Top Header Menu');
    }

    public function test_help_search_validates_missing_or_blank_queries(): void
    {
        $this->from('/help/menu')
            ->get(route('help.search', ['q' => '   ']))
            ->assertRedirect('/help/menu')
            ->assertSessionHasErrors('q');
    }

    public function test_help_search_returns_an_empty_result_set_for_unknown_terms(): void
    {
        $this->get(route('help.search', ['q' => 'no-such-help-content-9f31']))
            ->assertOk()
            ->assertViewHas('results', []);
    }
}
