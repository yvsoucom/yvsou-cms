<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Feature\\Search;

use App\\Models\\User;
use Tests\\TestCase;

final class SearchControllerTest extends TestCase
{
    public function test_public_keyword_search_renders_results(): void
    {
        $response = $this->post(route('search.search'), [
            'action' => 'keyword',
            'keyword' => 'needle',
        ]);

        $response->assertOk();
        $response->assertViewIs('search.searchkeyword');
        $response->assertViewHas('postlines', []);
    }

    public function test_public_keyword_search_rejects_blank_and_overlong_terms(): void
    {
        $blank = $this->from('/')->post(route('search.search'), [
            'action' => 'keyword',
            'keyword' => "   \n ",
        ]);
        $blank->assertRedirect('/');
        $blank->assertSessionHasErrors('keyword');

        $overlong = $this->from('/')->post(route('search.search'), [
            'action' => 'keyword',
            'keyword' => str_repeat('x', 201),
        ]);
        $overlong->assertRedirect('/');
        $overlong->assertSessionHasErrors('keyword');
    }

    public function test_private_keyword_search_redirects_guests_to_login(): void
    {
        $response = $this->post(route('search.search'), [
            'action' => 'mykeyword',
            'mykeyword' => 'needle',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_private_keyword_search(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->post(route('search.search'), [
            'action' => 'mykeyword',
            'mykeyword' => 'needle',
        ]);

        $response->assertOk();
        $response->assertViewIs('search.searchmykeyword');
        $response->assertViewHas('postlines', []);
    }

    public function test_private_directory_and_group_searches_require_authentication(): void
    {
        foreach (['mydir', 'mygroup'] as $action) {
            $response = $this->post(route('search.search'), ['action' => $action]);
            $response->assertRedirect(route('login'));
        }
    }

    public function test_unknown_search_action_returns_not_found(): void
    {
        $response = $this->post(route('search.search'), ['action' => 'unknown']);
        $response->assertNotFound();
    }
}
