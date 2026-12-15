<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Models\DomainManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainViewControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_the_authenticated_create_subdomain_form(): void
    {
        $this->get(route('domainview.createsub', ['groupid' => 'root.1']))
            ->assertRedirect(route('login'));
    }

    public function test_public_domain_page_returns_not_found_for_a_trashed_domain(): void
    {
        DomainManager::query()->create([
            'domainid' => 'trashed-domain.example',
            'userid' => 1,
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);

        $this->get(route('domainview.index', ['groupid' => 'trashed-domain.example']))
            ->assertNotFound();
    }

    public function test_public_domain_page_returns_not_found_when_an_explicit_parent_is_trashed(): void
    {
        DomainManager::query()->create([
            'domainid' => 'parent',
            'userid' => 1,
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);
        DomainManager::query()->create([
            'domainid' => 'parent.child',
            'userid' => 1,
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        \App\Models\DomainTreeChildId::query()->create([
            'domainid' => 'parent',
            'child_id' => 'child',
        ]);

        $this->get(route('domainview.index', ['groupid' => 'parent.child']))
            ->assertNotFound();
    }

    public function test_authenticated_user_receives_the_create_subdomain_form(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('domainview.createsub', ['groupid' => 'root.1']))
            ->assertOk()
            ->assertViewIs('domainview.createsub')
            ->assertViewHas('groupid', 'root.1');
    }
}
