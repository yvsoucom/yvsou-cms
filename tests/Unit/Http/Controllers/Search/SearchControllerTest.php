<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Search;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SearchControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_keyword_search_route_renders_an_empty_result_set_when_no_post_matches(): void
    {
        $this->post(route('search.search'), [
            'action' => 'keyword',
            'keyword' => 'term-with-no-matches-in-test-database',
        ])
            ->assertOk()
            ->assertViewIs('search.searchkeyword')
            ->assertViewHas('postlines', [])
            ->assertSee('Found 0 items');
    }

    public function test_keyword_search_rejects_missing_or_blank_terms(): void
    {
        $this->from('/search')
            ->post(route('search.search'), [
                'action' => 'keyword',
                'keyword' => '   ',
            ])
            ->assertRedirect('/search')
            ->assertSessionHasErrors('keyword');
    }

    public function test_keyword_search_rejects_overlong_terms(): void
    {
        $this->from('/search')
            ->post(route('search.search'), [
                'action' => 'keyword',
                'keyword' => str_repeat('x', 201),
            ])
            ->assertRedirect('/search')
            ->assertSessionHasErrors('keyword');
    }

    public function test_authenticated_user_can_run_personal_keyword_search(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('search.search'), [
            'action' => 'mykeyword',
            'mykeyword' => 'term-with-no-matches-in-test-database',
        ])
            ->assertOk()
            ->assertViewIs('search.searchmykeyword')
            ->assertViewHas('postlines', []);
    }

    public function test_authenticated_personal_keyword_search_rejects_blank_terms(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/search')
            ->post(route('search.search'), [
                'action' => 'mykeyword',
                'mykeyword' => '   ',
            ])
            ->assertRedirect('/search')
            ->assertSessionHasErrors('mykeyword');
    }

    public function test_personal_search_actions_redirect_guests_to_login(): void
    {
        foreach (['mykeyword', 'mydir', 'mygroup'] as $action) {
            $this->post(route('search.search'), ['action' => $action])
                ->assertRedirect(route('login'));
        }
    }

    public function test_unknown_search_action_returns_not_found(): void
    {
        $this->post(route('search.search'), ['action' => 'unknown'])
            ->assertNotFound();
    }
}
