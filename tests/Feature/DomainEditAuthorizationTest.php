<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainManager;
use App\Models\User;
use App\Services\LocaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DomainEditAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_directory_writer_who_is_not_the_owner_cannot_open_the_domain_metadata_editor(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $writer = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        $this->actingAs($writer)
            ->get(route('domainview.editdomain', ['groupid' => 'root.123']))
            ->assertForbidden();
    }

    #[Test]
    public function domain_owner_can_open_the_domain_metadata_editor(): void
    {
        $owner = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $lang = app(LocaleService::class)->getcurlang();

        DB::table('domain_dicts')->insert([
            'id' => 123,
            'title' => 'Owned domain',
            'lang' => $lang,
            'description' => 'Owned description',
        ]);

        $this->actingAs($owner)
            ->get(route('domainview.editdomain', ['groupid' => 'root.123']))
            ->assertOk()
            ->assertSee('id="title"', false)
            ->assertSee('name="title"', false)
            ->assertSee('space-y-2', false);
    }

    #[Test]
    public function a_domain_owner_cannot_open_the_metadata_editor_for_a_trashed_domain(): void
    {
        $owner = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.789',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('domainview.editdomain', ['groupid' => 'root.789']))
            ->assertNotFound();
    }

    #[Test]
    public function a_domain_owner_cannot_update_metadata_while_the_domain_is_trashed(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $lang = app(LocaleService::class)->getcurlang();

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.790',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);

        DB::table('domain_dicts')->insert([
            'id' => 790,
            'title' => 'Trashed title',
            'lang' => $lang,
            'description' => 'Original description',
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.790',
                'id' => 790,
                'lang' => $lang,
                'title' => 'Changed while trashed',
                'description' => 'Must remain unchanged',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('domain_dicts', [
            'id' => 790,
            'lang' => $lang,
            'title' => 'Trashed title',
            'description' => 'Original description',
        ]);
    }

    #[Test]
    public function owner_getting_an_editor_for_a_missing_localized_entry_receives_not_found(): void
    {
        $owner = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.456',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('domainview.editdomain', ['groupid' => 'root.456']))
            ->assertNotFound();
    }

    #[Test]
    public function an_admin_cannot_change_a_different_dictionary_id_by_tampering_with_the_hidden_id(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        DomainManager::query()->create([
            'userid' => $admin->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 456,
                'lang' => app(LocaleService::class)->getcurlang(),
                'title' => 'Tampered title',
                'description' => 'Tampered description',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function updating_a_nonexistent_localized_domain_entry_returns_not_found(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        DomainManager::query()->create([
            'userid' => $admin->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 123,
                'lang' => app(LocaleService::class)->getcurlang(),
                'title' => 'Missing translation',
                'description' => null,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function a_user_with_directory_write_permission_cannot_update_domain_metadata(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $writer = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        $lang = app(LocaleService::class)->getcurlang();
        DB::table('domain_dicts')->insert([
            'id' => 123,
            'title' => 'Original title',
            'lang' => $lang,
            'description' => 'Original description',
        ]);

        self::assertTrue($writer->canDomainRights('root.123', 'WRITEDIR'));
        self::assertFalse($writer->canDomainRights('root.123', 'WRITE'));

        $this->actingAs($writer)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 123,
                'lang' => $lang,
                'title' => 'Unauthorized title',
                'description' => 'Unauthorized description',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('domain_dicts', [
            'id' => 123,
            'lang' => $lang,
            'title' => 'Original title',
            'description' => 'Original description',
        ]);
    }

    #[Test]
    public function only_the_domain_owner_can_update_domain_metadata(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.123',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $lang = app(LocaleService::class)->getcurlang();
        DB::table('domain_dicts')->insert([
            'id' => 123,
            'title' => 'Original title',
            'lang' => $lang,
            'description' => 'Original description',
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 123,
                'lang' => $lang,
                'title' => 'Updated title',
                'description' => 'Updated description',
            ])
            ->assertRedirect(route('domainview.index', ['groupid' => 'root.123']));

        $this->assertDatabaseHas('domain_dicts', [
            'id' => 123,
            'lang' => $lang,
            'title' => 'Updated title',
            'description' => 'Updated description',
        ]);
    }

    #[Test]
    public function an_owner_cannot_use_a_tampered_role_key_to_change_domain_manager_identity(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'owned-domain',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.rights.update', ['groupid' => 'owned-domain']), [
                'role_key' => 'userid',
                'write' => 1,
                'read' => 1,
                'addchild' => 1,
                'showdir' => 1,
            ])
            ->assertSessionHasErrors('role_key');

        self::assertSame(
            $owner->id,
            (int) DomainManager::query()->where('domainid', 'owned-domain')->value('userid')
        );
    }

    #[Test]
    public function an_owner_opening_rights_for_a_missing_domain_receives_not_found(): void
    {
        $owner = User::factory()->create(['role' => 'user']);

        $this->actingAs($owner)
            ->get(route('domainview.rights.show', ['groupid' => 'missing-domain']))
            ->assertNotFound();
    }

    #[Test]
    public function updating_rights_for_a_missing_domain_returns_not_found_instead_of_success(): void
    {
        $owner = User::factory()->create(['role' => 'user']);

        $this->actingAs($owner)
            ->post(route('domainview.rights.update', ['groupid' => 'missing-domain']), [
                'role_key' => 'owner_rights',
                'write' => 1,
                'read' => 1,
                'addchild' => 0,
                'showdir' => 1,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function an_owner_can_update_an_allowed_domain_rights_field(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'owned-domain',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->post(route('domainview.rights.update', ['groupid' => 'owned-domain']), [
                'role_key' => 'owner_rights',
                'write' => 1,
                'read' => 1,
                'addchild' => 0,
                'showdir' => 1,
            ])
            ->assertRedirect(route('domainview.rights.show', ['groupid' => 'owned-domain']));

        self::assertSame(
            13,
            (int) DomainManager::query()->where('domainid', 'owned-domain')->value('owner_rights')
        );
    }

    #[Test]
    public function permanent_domain_deletion_uses_delete_route_and_requires_a_trashed_owned_domain(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $domain = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'domain-to-delete',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);

        $route = app('router')->getRoutes()->getByName('domainview.destroy');
        self::assertNotNull($route);
        self::assertSame(['DELETE'], $route->methods());
        self::assertSame('App\\Http\\Controllers\\DomainViewController@destroy', $route->getActionName());

        config(['app.pro' => true]);
        $this->actingAs($owner)
            ->delete(route('domainview.destroy', ['groupid' => $domain->domainid]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('domain_managers', [
            'domainid' => $domain->domainid,
        ]);

        $active = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'active-domain',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->delete(route('domainview.destroy', ['groupid' => $active->domainid]))
            ->assertStatus(409);
    }

    #[Test]
    public function a_non_owner_cannot_permanently_delete_a_trashed_domain(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $domain = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'owned-trashed-domain',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);

        config(['app.pro' => true]);
        $this->actingAs($other)
            ->delete(route('domainview.destroy', ['groupid' => $domain->domainid]))
            ->assertForbidden();
    }

    #[Test]
    public function trash_and_restore_change_only_the_selected_domain(): void
    {
        config(['app.pro' => true]);
        $owner = User::factory()->create(['role' => 'user']);
        $parent = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'independent-parent',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        $child = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'independent-parent.77',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => 'independent-parent',
            'child_id' => 77,
        ]);

        $this->actingAs($owner)
            ->patch(route('domainview.trash', ['groupid' => $parent->domainid]))
            ->assertRedirect();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => true,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => false,
        ]);

        $this->actingAs($owner)
            ->patch(route('domainview.untrash', ['groupid' => $parent->domainid]))
            ->assertRedirect();

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => false,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => false,
        ]);
    }

    #[Test]
    public function permanent_delete_requires_every_descendant_to_be_trashed(): void
    {
        config(['app.pro' => true]);
        $owner = User::factory()->create(['role' => 'user']);
        $parent = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'delete-parent',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);
        $child = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'delete-parent.88',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => 'delete-parent',
            'child_id' => 88,
        ]);

        $this->actingAs($owner)
            ->delete(route('domainview.destroy', ['groupid' => $parent->domainid]))
            ->assertStatus(409);

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $parent->domainid,
            'bTrash' => true,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $child->domainid,
            'bTrash' => false,
        ]);
    }

    #[Test]
    public function directory_write_bit_grants_writedir_but_not_domain_metadata_write(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $user->id,
            'domainid' => 'writable-domain',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        self::assertTrue($user->canDomainRights('writable-domain', 'WRITEDIR'));
        self::assertFalse($user->canDomainRights('writable-domain', 'WRITE'));
    }

    #[Test]
    public function read_only_rights_do_not_grant_directory_write(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => User::factory()->create(['role' => 'user'])->id,
            'domainid' => 'read-only-domain',
            'm_type' => 'c',
            'any_user_rights' => 4,
            'cDate' => now(),
        ]);

        self::assertFalse($user->canDomainRights('read-only-domain', 'WRITEDIR'));
    }

    #[Test]
    public function directory_read_and_write_permissions_do_not_grant_child_creation(): void
    {
        $writer = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'parent-domain',
            'm_type' => 'c',
            'any_user_rights' => 12,
            'cDate' => now(),
        ]);

        $this->actingAs($writer)
            ->post(route('domainview.storesub'), [
                'groupid' => 'parent-domain',
                'titles' => ['en' => 'Unauthorized child'],
                'descriptions' => ['en' => 'Must not be created'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('domain_dicts', [
            'title' => 'Unauthorized child',
        ]);
    }

    #[Test]
    public function addsub_permission_allows_child_domain_creation(): void
    {
        $creator = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'parent-domain',
            'm_type' => 'c',
            'any_user_rights' => 2,
            'cDate' => now(),
        ]);

        $this->actingAs($creator)
            ->post(route('domainview.storesub'), [
                'groupid' => 'parent-domain',
                'titles' => ['en' => 'Authorized child'],
                'descriptions' => ['en' => 'Created with ADDSUB'],
            ])
            ->assertRedirect();

        $child = DomainManager::query()
            ->where('userid', $creator->id)
            ->where('m_type', 'c')
            ->where('domainid', 'like', 'parent-domain.%')
            ->first();

        $this->assertNotNull($child);
        $this->assertDatabaseHas('domain_dicts', [
            'id' => (int) substr($child->domainid, strrpos($child->domainid, '.') + 1),
            'title' => 'Authorized child',
            'lang' => app(LocaleService::class)->getcurlang(),
        ]);
    }


    #[Test]
    public function a_directory_writer_without_addsub_cannot_open_the_child_domain_form(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $writer = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'parent-writable',
            'm_type' => 'c',
            'any_user_rights' => 12,
            'cDate' => now(),
        ]);

        $this->actingAs($writer)
            ->get(route('domainview.createsub', ['groupid' => 'parent-writable']))
            ->assertForbidden();
    }

    #[Test]
    public function child_domain_form_uses_the_shared_validation_summary_after_invalid_submission(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $creator = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'parent-validation',
            'm_type' => 'c',
            'any_user_rights' => 2,
            'cDate' => now(),
        ]);

        $formUrl = route('domainview.createsub', ['groupid' => 'parent-validation']);
        $locale = app()->getLocale();

        $response = $this->actingAs($creator)
            ->from($formUrl)
            ->post(route('domainview.storesub'), [
                'groupid' => 'parent-validation',
                'titles' => [],
            ]);

        $response->assertRedirect($formUrl)->assertSessionHasErrors("titles.{$locale}");

        $this->get($formUrl)
            ->assertOk()
            ->assertSee('role="alert"', false)
            ->assertSee('Please correct the following errors:')
            ->assertSee('field is required');
    }

    #[Test]
    public function a_user_with_addsub_can_open_the_child_domain_form(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $creator = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'parent-addsub',
            'm_type' => 'c',
            'any_user_rights' => 2,
            'cDate' => now(),
        ]);

        $this->actingAs($creator)
            ->get(route('domainview.createsub', ['groupid' => 'parent-addsub']))
            ->assertOk()
            ->assertViewIs('domainview.createsub')
            ->assertSee('id="title-en"', false)
            ->assertSee('name="titles[en]"', false)
            ->assertSee('space-y-2', false);
    }



    #[Test]
    public function the_domain_rights_page_uses_the_shared_responsive_table_and_alert_components(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'rights-ui',
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('domainview.rights.show', ['groupid' => 'rights-ui']))
            ->assertOk()
            ->assertSee('role="region"', false)
            ->assertSee('Domain role permissions table')
            ->assertSee('<table', false);
    }

    #[Test]
    public function reusable_confirmation_dialog_preserves_form_fields_and_accessible_dialog_semantics(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-confirm-dialog
                name="confirm-test"
                action="/domains/42/public"
                title="Make this domain public?"
                message="This changes domain visibility."
                trigger-label="Make public"
                confirm-label="Confirm"
                method="PATCH"
            >
                <x-slot:fields>
                    <input type="hidden" name="groupid" value="root.42">
                </x-slot:fields>
            </x-confirm-dialog>
        BLADE);

        self::assertStringContainsString('action="/domains/42/public"', $html);
        self::assertStringContainsString('method="POST"', $html);
        self::assertStringContainsString('name="_method"', $html);
        self::assertStringContainsString('value="PATCH"', $html);
        self::assertStringContainsString('name="groupid"', $html);
        self::assertStringContainsString('value="root.42"', $html);
        self::assertStringContainsString('role="dialog"', $html);
        self::assertStringContainsString('aria-modal="true"', $html);
        self::assertStringContainsString('aria-label="Make this domain public?"', $html);
    }

    #[Test]
    public function shared_button_components_keep_safe_default_types_and_allow_type_overrides(): void
    {
        $primary = Blade::render('<x-primary-button>Save</x-primary-button>');
        $secondary = Blade::render('<x-secondary-button>Cancel</x-secondary-button>');
        $danger = Blade::render('<x-danger-button>Delete</x-danger-button>');
        $secondarySubmit = Blade::render('<x-secondary-button type="submit">Submit</x-secondary-button>');

        self::assertStringContainsString('type="submit"', $primary);
        self::assertStringContainsString('ui-button-primary', $primary);
        self::assertStringContainsString('type="button"', $secondary);
        self::assertStringContainsString('ui-button-secondary', $secondary);
        self::assertStringContainsString('type="submit"', $danger);
        self::assertStringContainsString('ui-button-danger', $danger);
        self::assertStringContainsString('type="submit"', $secondarySubmit);
    }

    #[Test]
    public function shared_alert_component_uses_status_and_alert_roles_according_to_severity(): void
    {
        $success = Blade::render('<x-alert type="success">Saved.</x-alert>');
        $error = Blade::render('<x-alert type="error">Could not save.</x-alert>');

        self::assertStringContainsString('role="status"', $success);
        self::assertStringContainsString('aria-live="polite"', $success);
        self::assertStringContainsString('Saved.', $success);
        self::assertStringContainsString('role="alert"', $error);
        self::assertStringContainsString('aria-live="assertive"', $error);
        self::assertStringContainsString('Could not save.', $error);
    }


}
