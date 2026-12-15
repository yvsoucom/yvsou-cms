<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HomeControllerTest extends TestCase
{
    use RefreshDatabase;
    public function test_public_home_page_renders_without_authentication(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertViewIs('home');
    }

    public function test_public_information_pages_render_localized_content(): void
    {
        foreach ([
            'about' => 'page.about',
            'contact' => 'page.contact',
            'profile' => 'page.profile',
            'terms' => 'page.terms',
            'privacy' => 'page.privacy',
        ] as $route => $view) {
            $this->get(route($route))
                ->assertOk()
                ->assertViewIs($view)
                ->assertViewHas('aboutText');
        }
    }
}
