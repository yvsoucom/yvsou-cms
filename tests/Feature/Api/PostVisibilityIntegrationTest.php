<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\PostAccessService;
use App\Services\ConstantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PostVisibilityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_post_in_public_domain_is_visible_to_anonymous_reader(): void
    {
        [, $post] = $this->makePostFixture('public.example', false);

        $this->getJson('/api/v1/posts/'.$post->id)
            ->assertOk()
            ->assertJsonFragment(['post_title' => 'Visibility fixture']);
    }

    public function test_private_domain_post_is_hidden_from_anonymous_reader(): void
    {
        [, $post] = $this->makePostFixture('private.example', true);

        $this->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
    }

    public function test_public_post_with_read_permission_is_included_in_the_api_post_list_without_controller_loading_rights(): void
    {
        [, $post] = $this->makePostFixture('public-list.example', false);

        $this->getJson('/api/v1/posts')
            ->assertOk()
            ->assertJsonFragment(['id' => $post->id, 'post_title' => 'Visibility fixture']);
    }

    public function test_search_uses_shared_authorization_when_rights_are_not_in_the_controller_projection(): void
    {
        [, $post] = $this->makePostFixture('public-search.example', false);

        $this->getJson('/api/v1/search?q=Visibility')
            ->assertOk()
            ->assertJsonFragment(['id' => $post->id, 'post_title' => 'Visibility fixture']);
    }

    public function test_shared_access_service_hydrates_rights_for_a_partially_selected_post(): void
    {
        [, $post] = $this->makePostFixture('partial-projection.example', false);
        $partialPost = DomainPost::query()->select(['id', 'post_title', 'post_content'])->findOrFail($post->id);

        self::assertArrayNotHasKey('rights', $partialPost->getAttributes());
        self::assertTrue(app(PostAccessService::class)->canRead(null, $partialPost));
    }

    public function test_shared_access_service_uses_an_explicit_actor_without_auth_guard_state(): void
    {
        [, $post] = $this->makePostFixture('explicit-actor.example', true);
        $member = $this->makeUser('explicit-actor-member');
        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => 'explicit-actor.example',
            'checked' => 0,
            'rights' => false,
            'name4group' => $member->alias_name,
        ]);

        $access = app(PostAccessService::class);

        self::assertTrue($access->canRead($member, $post));
        self::assertFalse($access->canRead(null, $post));
        self::assertTrue($access->canWriteToDomain($member, 'explicit-actor.example'));
        self::assertFalse($member->canUpdateDomainRights('explicit-actor.example'));
    }

    public function test_private_domain_post_is_visible_to_active_member(): void
    {
        [$owner, $post] = $this->makePostFixture('member.example', true);
        $member = $this->makeUser('member');
        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => 'member.example',
            'checked' => 0,
            'rights' => false,
            'name4group' => $member->alias_name,
        ]);

        $this->actingAs($member)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }

    public function test_private_domain_post_is_visible_to_directly_granted_user(): void
    {
        [, $post] = $this->makePostFixture('direct-grant.example', true);
        $grantee = $this->makeUser('direct-grantee');
        DB::table('domain_grant_users')->insert([
            'domainid' => 'direct-grant.example',
            'userid' => $grantee->id,
        ]);

        $this->actingAs($grantee)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }

    public function test_private_domain_post_is_visible_to_member_of_granted_group(): void
    {
        [, $post] = $this->makePostFixture('group-grant.example', true);
        $member = $this->makeUser('group-grantee');
        DomainManager::query()->create([
            'domainid' => 'granted-members.example',
            'userid' => $this->makeUser('granted-owner')->id,
            'm_type' => 'c',
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => 'granted-members.example',
            'checked' => 0,
            'rights' => false,
            'name4group' => $member->alias_name,
        ]);
        DB::table('domain_grant_groups')->insert([
            'domainid' => 'group-grant.example',
            'grant_domain' => 'granted-members.example',
        ]);

        $this->actingAs($member)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }

    public function test_post_author_can_read_an_active_private_domain_post_without_membership(): void
    {
        [, $post] = $this->makePostFixture('private-author.example', true);
        $author = User::query()->findOrFail($post->post_author);

        $this->actingAs($author)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }

    public function test_post_author_can_comment_on_an_active_private_domain_post_without_membership(): void
    {
        [, $post] = $this->makePostFixture('private-author-comment.example', true);
        $author = User::query()->findOrFail($post->post_author);

        $this->actingAs($author);

        self::assertTrue(app(PostAccessService::class)->canComment($author, $post));
    }

    public function test_private_domain_post_is_visible_to_domain_owner(): void
    {
        [$owner, $post] = $this->makePostFixture('owner.example', true);
        $this->actingAs($owner)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }

    public function test_private_domain_post_is_visible_to_administrator_when_admin_bypass_is_enabled(): void
    {
        $previousSetting = ConstantService::$adminHasAllRights;
        ConstantService::$adminHasAllRights = true;

        try {
            [, $post] = $this->makePostFixture('admin.example', true);
            $admin = $this->makeUser('administrator', 'admin');

            $this->actingAs($admin)->getJson('/api/v1/posts/'.$post->id)->assertOk();
        } finally {
            ConstantService::$adminHasAllRights = $previousSetting;
        }
    }

    public function test_post_in_trashed_domain_is_not_visible_to_non_privileged_member(): void
    {
        [, $post] = $this->makePostFixture('trashed.example', true, true);
        $member = $this->makeUser('trashed-member');
        DomainName::query()->create([
            'userid' => $member->id,
            'domainid' => 'trashed.example',
            'checked' => 0,
            'rights' => false,
            'name4group' => $member->alias_name,
        ]);

        $this->actingAs($member)->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
    }

    public function test_unpublished_post_is_not_visible_to_anonymous_reader(): void
    {
        [, $post] = $this->makePostFixture('draft.example', false, false, 1);

        $this->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
    }

    public function test_trashed_domain_is_hidden_from_post_author_and_administrator(): void
    {
        [, $post] = $this->makePostFixture('trashed-privileged.example', false, true);
        $author = User::query()->findOrFail($post->post_author);
        $admin = $this->makeUser('trashed-domain-admin', 'admin');

        $this->actingAs($author)->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
    }

    public function test_post_with_only_trashed_associations_is_hidden_from_author_and_administrator(): void
    {
        [, $post] = $this->makePostFixture('trashed-association-privileged.example', false);
        DomainPostId::query()->where('postid', $post->id)->update(['isTrash' => true]);
        $author = User::query()->findOrFail($post->post_author);
        $admin = $this->makeUser('trashed-association-admin', 'admin');

        $this->actingAs($author)->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/posts/'.$post->id)->assertNotFound();
    }

    private function makePostFixture(
        string $domainId,
        bool $private,
        bool $trashed = false,
        int $status = 0
    ): array {
        $owner = $this->makeUser('owner-'.str_replace('.', '-', $domainId));
        $author = $this->makeUser('author-'.str_replace('.', '-', $domainId));

        DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'any_user_rights' => 255,
            'bHide' => $private,
            'bTrash' => $trashed,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $post = DomainPost::query()->create([
            'post_title' => 'Visibility fixture',
            'post_author' => $author->id,
            'revised_author' => $author->id,
            'post_content' => 'API visibility integration test.',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => $status,
            'ip' => '127.0.0.1',
            'md5code' => md5($domainId),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $domainId,
            'lang' => 1,
            'guserid' => $author->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return [$owner, $post];
    }

    private function makeUser(string $prefix, string $role = 'user'): User
    {
        return User::query()->create([
            'name' => $prefix.'-'.uniqid(),
            'alias_name' => $prefix.'-alias-'.uniqid(),
            'email' => $prefix.'-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => $role,
        ]);
    }
}
