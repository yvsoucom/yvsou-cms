<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Search;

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
}
