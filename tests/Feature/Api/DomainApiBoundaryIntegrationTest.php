<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainDict;
use App\Models\DomainManager;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainApiBoundaryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_list_identifier_resolves_show_endpoint_by_domainid(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, 'API domain');

        $list = $this->getJson('/api/v1/domains')->assertOk();
        $this->assertSame(
            $domain->domainid,
            $list->json('data.data.0.domainid')
        );

        $this->getJson('/api/v1/domains/' . $domain->domainid)
            ->assertOk()
            ->assertJsonPath('data.domainid', $domain->domainid)
            ->assertJsonPath('data.dictionary_id', (int) $domain->domainid)
            ->assertJsonPath('data.original_title', 'API domain');
    }

    public function test_domain_list_returns_requested_translation_and_original_dictionary_identity(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, 'Original title');
        $dictionaryId = (int) $domain->domainid;

        DB::table('domain_trees')->insert([
            'id' => $dictionaryId,
            'lang' => 1,
            'domain_dict_name' => '中文标题',
            'description' => '中文描述',
        ]);

        $this->getJson('/api/v1/domains?lang=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.domainid', $domain->domainid)
            ->assertJsonPath('data.data.0.dictionary_id', $dictionaryId)
            ->assertJsonPath('data.data.0.title', '中文标题')
            ->assertJsonPath('data.data.0.title_lang', 1)
            ->assertJsonPath('data.data.0.original_title', 'Original title')
            ->assertJsonPath('data.data.0.original_lang', 30)
            ->assertJsonPath('data.data.0.description', '中文描述');

        $this->getJson('/api/v1/domains?lang=30')
            ->assertOk()
            ->assertJsonPath('data.data.0.title', 'Original title')
            ->assertJsonPath('data.data.0.title_lang', 30);
    }

    public function test_domain_list_rejects_an_unsupported_display_language(): void
    {
        $this->getJson('/api/v1/domains?lang=999')->assertUnprocessable();
    }

    public function test_owner_can_update_domain_by_domainid_but_cannot_change_internal_type_or_trash_state(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, 'Owned domain');
        $token = $this->token($owner);

        $this->withToken($token)
            ->patchJson('/api/v1/domains/' . $domain->domainid, [
                'any_user_rights' => 7,
                'm_type' => 'm',
                'bTrash' => true,
            ])
            ->assertOk();

        $domain->refresh();
        $this->assertSame(7, (int) $domain->any_user_rights);
        $this->assertSame('c', $domain->m_type);
        $this->assertFalse((bool) $domain->bTrash);
    }

    public function test_non_owner_cannot_update_or_trash_another_users_domain(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $domain = $this->makeDomain($owner, 'Private domain');
        $token = $this->token($outsider);

        $this->withToken($token)
            ->patchJson('/api/v1/domains/' . $domain->domainid, ['bHide' => true])
            ->assertForbidden();

        $this->withToken($token)
            ->deleteJson('/api/v1/domains/' . $domain->domainid)
            ->assertForbidden();

        $this->assertFalse((bool) $domain->fresh()->bTrash);
    }


    public function test_current_user_permissions_returns_owner_rights_and_hides_private_domains_from_outsiders(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $domain = $this->makeDomain($owner, 'Permission endpoint domain');

        $this->withToken($this->token($owner))
            ->getJson('/api/v1/auth/permissions?domain_id=' . $domain->domainid)
            ->assertOk()
            ->assertJsonPath('data.domain.id', $domain->domainid)
            ->assertJsonPath('data.domain.is_owner', true)
            ->assertJsonPath('data.domain.manage_domain', true);

        $domain->update(['bHide' => true]);

        $this->withToken($this->token($outsider))
            ->getJson('/api/v1/auth/permissions?domain_id=' . $domain->domainid)
            ->assertNotFound();
    }


    public function test_current_user_permissions_requires_domains_read_for_domain_details(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, 'Scoped permission domain');
        $token = app(ApiTokenService::class)->issue(
            $owner,
            'user',
            ['posts.read'],
            'without-domain-read'
        );

        $this->withToken($token)
            ->getJson('/api/v1/auth/permissions')
            ->assertOk()
            ->assertJsonPath('data.api_scopes', ['posts.read'])
            ->assertJsonPath('data.domain', null);

        $this->withToken($token)
            ->getJson('/api/v1/auth/permissions?domain_id=' . $domain->domainid)
            ->assertForbidden();
    }

    public function test_domain_creation_generates_numeric_identity_and_persists_canonical_title(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $token = $this->token($owner);

        $response = $this->withToken($token)
            ->postJson('/api/v1/domains', [
                'parent_domainid' => '0',
                'title' => 'API-created domain',
                'lang' => 30,
                'description' => 'Created through the API',
                'bTrash' => true,
                'domainid' => 'caller-controlled.example',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domainid']);

        $this->assertDatabaseCount('domain_dicts', 0);

        $response = $this->withToken($token)
            ->postJson('/api/v1/domains', [
                'parent_domainid' => '0',
                'title' => 'API-created domain',
                'lang' => 30,
                'description' => 'Created through the API',
                'bTrash' => true,
            ])
            ->assertCreated();

        $domainId = (string) $response->json('data.domainid');
        $this->assertMatchesRegularExpression('/^[0-9]+$/', $domainId);

        $this->assertDatabaseHas('domain_dicts', [
            'id' => (int) $domainId,
            'title' => 'API-created domain',
            'lang' => 30,
            'description' => 'Created through the API',
        ]);
        $this->assertDatabaseHas('domain_title_registry', [
            'domain_id' => (int) $domainId,
            'lang' => 30,
            'normalized_title' => 'api-created domain',
        ]);
        $this->assertDatabaseHas('domain_id_manages', [
            'userid' => $owner->id,
            'dictid' => (int) $domainId,
            'm_type' => 'c',
        ]);
        $this->assertDatabaseHas('domain_tree_child_ids', [
            'domainid' => '0',
            'child_id' => (int) $domainId,
        ]);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bTrash' => 0,
        ]);
    }

    public function test_api_child_domain_uses_numeric_final_segment_and_same_language_title_uniqueness(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $this->token($admin);

        $parent = $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => '0',
            'title' => 'API parent',
            'lang' => 30,
        ])->assertCreated()->json('data.domainid');

        $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => '0',
            'title' => 'API parent',
            'lang' => 30,
        ])->assertUnprocessable();

        $childResponse = $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => $parent,
            'title' => 'API child',
            'lang' => 30,
        ])->assertCreated();

        $childId = (string) $childResponse->json('data.domainid');
        $this->assertMatchesRegularExpression('/^' . preg_quote((string) $parent, '/') . '\\.[0-9]+$/', $childId);
        $this->withToken($token)->getJson('/api/v1/domains/' . $childId)
            ->assertOk()
            ->assertJsonPath('data.domainid', $childId);

        $this->assertDatabaseHas('domain_tree_child_ids', [
            'domainid' => $parent,
            'child_id' => (int) substr($childId, strrpos($childId, '.') + 1),
        ]);
    }

    public function test_non_admin_cannot_create_a_root_domain_through_the_api(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $token = $this->token($user);

        $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => '0',
            'title' => 'Forbidden root',
            'lang' => 30,
        ])->assertForbidden();

        $this->assertDatabaseMissing('domain_dicts', ['title' => 'Forbidden root']);
    }


    public function test_domain_endpoints_reject_non_numeric_dictionary_path_segments(): void
    {
        $this->getJson('/api/v1/domains/not-a-dictionary-id')->assertNotFound();
        $this->getJson('/api/v1/domains/12.invalid')->assertNotFound();
        $this->getJson('/api/v1/domains/12.invalid/membership')->assertNotFound();
    }

    public function test_domain_creation_requires_both_original_title_and_language(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $this->token($admin);

        $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => '0',
            'lang' => 30,
        ])->assertUnprocessable()->assertJsonValidationErrors(['title']);

        $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => '0',
            'title' => 'Missing language',
        ])->assertUnprocessable()->assertJsonValidationErrors(['lang']);

        $this->withToken($token)->postJson('/api/v1/domains', [
            'parent_domainid' => 'legacy.parent',
            'title' => 'Invalid parent path',
            'lang' => 30,
        ])->assertUnprocessable()->assertJsonValidationErrors(['parent_domainid']);

        $this->assertDatabaseCount('domain_dicts', 0);
    }

    public function test_domain_list_does_not_return_legacy_non_numeric_identifiers(): void
    {
        $owner = User::factory()->create();
        $canonical = $this->makeDomain($owner, 'Canonical domain');

        DomainManager::query()->create([
            'domainid' => 'legacy-domain.example',
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $response = $this->getJson('/api/v1/domains')->assertOk();
        $identifiers = collect($response->json('data.data'))
            ->pluck('domainid')
            ->all();

        $this->assertContains($canonical->domainid, $identifiers);
        $this->assertNotContains('legacy-domain.example', $identifiers);
    }

    private function makeDomain(User $owner, string $title): DomainManager
    {
        $dict = DomainDict::query()->create([
            'title' => $title,
            'lang' => 30,
            'description' => null,
        ]);

        DB::table('domain_title_registry')->insert([
            'domain_id' => $dict->id,
            'lang' => 30,
            'title' => $title,
            'normalized_title' => mb_strtolower($title, 'UTF-8'),
        ]);
        DB::table('domain_id_manages')->insert([
            'userid' => $owner->id,
            'dictid' => $dict->id,
            'm_type' => 'c',
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '0',
            'child_id' => $dict->id,
        ]);

        return DomainManager::query()->create([
            'domainid' => (string) $dict->id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['domains.read', 'domains.write'],
            'domain-boundary-test'
        );
    }
}
