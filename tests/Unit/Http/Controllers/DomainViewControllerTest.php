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
            'domainid' => 'parent.2',
            'userid' => 1,
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        \App\Models\DomainTreeChildId::query()->create([
            'domainid' => 'parent',
            'child_id' => 2,
        ]);

        $this->get(route('domainview.index', ['groupid' => 'parent.2']))
            ->assertNotFound();
    }


    public function test_subdomain_creation_is_rejected_when_the_selected_parent_is_trashed(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'trashed-parent-for-create',
            'm_type' => 'c',
            'owner_rights' => 2,
            'bTrash' => true,
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.storesub'), [
                'groupid' => 'trashed-parent-for-create',
                'titles' => ['en' => 'Must not be created'],
                'descriptions' => ['en' => 'A trashed parent cannot receive children.'],
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('domain_managers', [
            'domainid' => 'trashed-parent-for-create.1',
        ]);
        $this->assertDatabaseCount('domain_dicts', 0);
    }

    public function test_subdomain_creation_remains_available_under_an_active_parent_with_add_child_right(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'active-parent-for-create',
            'm_type' => 'c',
            'owner_rights' => 2,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.storesub'), [
                'groupid' => 'active-parent-for-create',
                'titles' => ['en' => 'Allowed child'],
                'descriptions' => ['en' => 'Created under an active parent.'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => 'active-parent-for-create.1',
            'userid' => $owner->id,
            'bTrash' => false,
        ]);
        $this->assertDatabaseHas('domain_tree_child_ids', [
            'domainid' => 'active-parent-for-create',
            'child_id' => 1,
        ]);
    }

    public function test_user_with_add_child_permission_receives_the_create_subdomain_form(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $user->id,
            'domainid' => 'root.1',
            'm_type' => 'c',
            'owner_rights' => 2,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('domainview.createsub', ['groupid' => 'root.1']))
            ->assertOk()
            ->assertViewIs('domainview.createsub')
            ->assertViewHas('groupid', 'root.1');
    }

    public function test_domain_workspace_shows_post_actions_but_hides_management_actions_from_a_directory_writer(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $writer = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'owner_rights' => 15,
            'any_user_rights' => 8,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $lang = app(\App\Services\LocaleService::class)->getcurlang();
        \Illuminate\Support\Facades\DB::table('domain_dicts')->insert([
            'id' => 123,
            'title' => 'Writer-visible domain',
            'lang' => $lang,
            'description' => 'A domain used to test permission-aware controls.',
        ]);

        $this->actingAs($writer)
            ->get(route('domainview.index', ['groupid' => 'root.123']))
            ->assertOk()
            ->assertSee('Writer-visible domain')
            ->assertSee(route('post.create', ['groupid' => 'root.123']))
            ->assertDontSee(route('domainview.createsub', ['groupid' => 'root.123']))
            ->assertDontSee(route('domainview.editdomain', ['groupid' => 'root.123']))
            ->assertDontSee(route('domainview.rights.show', ['groupid' => 'root.123']));
    }


}
