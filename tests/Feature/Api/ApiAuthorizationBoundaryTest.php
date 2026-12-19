<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainComment;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\ConstantService;
use App\Services\DomainAdministrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ApiAuthorizationBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_grant_api_uses_the_domain_identifier_and_checks_owner_authority(): void
    {
        $owner = $this->makeUser();
        $outsider = $this->makeUser();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '400',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $ownerToken = app(ApiTokenService::class)->issue(
            $owner,
            'user',
            ['domains.permissions'],
            'domain-owner'
        );
        $outsiderToken = app(ApiTokenService::class)->issue(
            $outsider,
            'user',
            ['domains.permissions'],
            'domain-outsider'
        );

        $this->withToken($ownerToken)
            ->getJson('/api/v1/domains/400/grants')
            ->assertOk()
            ->assertJsonPath('message', 'Domain grants fetched');

        $this->withToken($outsiderToken)
            ->getJson('/api/v1/domains/400/grants')
            ->assertForbidden();

        $grantee = $this->makeUser();

        $this->withToken($outsiderToken)
            ->postJson('/api/v1/domains/400/grants', [
                'type' => 'user',
                'user_id' => $grantee->id,
            ])
            ->assertForbidden();

        $this->withToken($ownerToken)
            ->postJson('/api/v1/domains/400/grants', [
                'type' => 'user',
                'user_id' => $grantee->id,
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Domain grant saved');

        $grantId = (int) DB::table('domain_grant_users')
            ->where('domainid', '400')
            ->where('userid', $grantee->id)
            ->value('id');

        self::assertGreaterThan(0, $grantId);

        $this->withToken($ownerToken)
            ->deleteJson('/api/v1/domains/400/grants/user/'.$grantId)
            ->assertOk()
            ->assertJsonPath('message', 'Domain grant deleted');

        self::assertDatabaseMissing('domain_grant_users', ['id' => $grantId]);
    }

    public function test_domain_administration_respects_the_configured_admin_override(): void
    {
        $owner = $this->makeUser();
        $admin = User::query()->create([
            'name' => 'api-admin-'.uniqid(),
            'alias_name' => 'api-admin-alias-'.uniqid(),
            'email' => 'api-admin-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'admin',
        ]);
        $domain = DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '401',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $previous = ConstantService::$adminHasAllRights;
        try {
            ConstantService::$adminHasAllRights = false;
            self::assertFalse(app(DomainAdministrationService::class)->canManage($admin, $domain));
            self::assertTrue(app(DomainAdministrationService::class)->canManage($owner, $domain));

            ConstantService::$adminHasAllRights = true;
            self::assertTrue(app(DomainAdministrationService::class)->canManage($admin, $domain));
        } finally {
            ConstantService::$adminHasAllRights = $previous;
        }
    }

    public function test_domain_visibility_and_capability_api_share_admin_override_policy(): void
    {
        $owner = $this->makeUser();
        $admin = User::query()->create([
            'name' => 'visibility-admin-'.uniqid(),
            'alias_name' => 'visibility-admin-alias-'.uniqid(),
            'email' => 'visibility-admin-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'admin',
        ]);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '402',
            'm_type' => 'c',
            'bHide' => true,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        $token = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['domains.read'],
            'domain-capability-admin'
        );

        $previous = ConstantService::$adminHasAllRights;
        try {
            ConstantService::$adminHasAllRights = false;
            $this->withToken($token)
                ->getJson('/api/v1/auth/permissions?domain_id=402')
                ->assertNotFound();

            ConstantService::$adminHasAllRights = true;
            $this->withToken($token)
                ->getJson('/api/v1/auth/permissions?domain_id=402')
                ->assertOk()
                ->assertJsonPath('data.domain.can_view', true)
                ->assertJsonPath('data.domain.manage_domain', true)
                ->assertJsonPath('data.domain.manage_members', true)
                ->assertJsonPath('data.domain.manage_permissions', true);
        } finally {
            ConstantService::$adminHasAllRights = $previous;
        }
    }

    public function test_api_membership_approval_rechecks_current_domain_owner_inside_the_service(): void
    {
        $previous = ConstantService::$adminHasAllRights;
        ConstantService::$adminHasAllRights = false;
        try {
            $formerOwner = $this->makeUser();
            $currentOwner = $this->makeUser();
            $member = $this->makeUser();

            DomainManager::query()->create([
                'userid' => $currentOwner->id,
                'domainid' => '701',
                'm_type' => 'c',
                'bHide' => false,
                'bTrash' => false,
                'cDate' => now(),
            ]);
            DomainName::query()->create([
                'domainid' => '701',
                'userid' => $member->id,
                'checked' => 2,
                'name4group' => 'Pending member',
            ]);
            $token = app(ApiTokenService::class)->issue(
                $formerOwner,
                'user',
                ['domains.members'],
                'former-domain-owner'
            );

            $this->withToken($token)
                ->patchJson('/api/v1/domains/701/membership-requests/'.$member->id.'/approve')
                ->assertForbidden();

            $this->assertDatabaseHas('domain_names', [
                'domainid' => '701',
                'userid' => $member->id,
                'checked' => 2,
            ]);
        } finally {
            ConstantService::$adminHasAllRights = $previous;
        }
    }

    public function test_api_membership_removal_rechecks_current_domain_owner_inside_the_service(): void
    {
        $previous = ConstantService::$adminHasAllRights;
        ConstantService::$adminHasAllRights = false;
        try {
            $formerOwner = $this->makeUser();
            $currentOwner = $this->makeUser();
            $member = $this->makeUser();

            DomainManager::query()->create([
                'userid' => $currentOwner->id,
                'domainid' => '702',
                'm_type' => 'c',
                'bHide' => false,
                'bTrash' => false,
                'cDate' => now(),
            ]);
            DomainName::query()->create([
                'domainid' => '702',
                'userid' => $member->id,
                'checked' => 0,
                'name4group' => 'Active member',
            ]);
            $token = app(ApiTokenService::class)->issue(
                $formerOwner,
                'user',
                ['domains.members'],
                'former-domain-owner-remove'
            );

            $this->withToken($token)
                ->deleteJson('/api/v1/domains/702/members/'.$member->id)
                ->assertForbidden();

            $this->assertDatabaseHas('domain_names', [
                'domainid' => '702',
                'userid' => $member->id,
                'checked' => 0,
            ]);
        } finally {
            ConstantService::$adminHasAllRights = $previous;
        }
    }

    public function test_api_domain_lifecycle_uses_shared_owner_authorization_and_state_transitions(): void
    {
        $owner = $this->makeUser();
        $outsider = $this->makeUser();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '603',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);
        $ownerToken = app(ApiTokenService::class)->issue($owner, 'user', ['domains.write'], 'lifecycle-owner');
        $outsiderToken = app(ApiTokenService::class)->issue($outsider, 'user', ['domains.write'], 'lifecycle-outsider');
        $previousPro = config('app.pro');

        try {
            config(['app.pro' => false]);
            $this->withToken($ownerToken)
                ->deleteJson('/api/v1/domains/603')
                ->assertForbidden()
                ->assertJsonPath('message', 'Pro access is required for domain trash operations');

            config(['app.pro' => true]);
            $this->withToken($outsiderToken)
                ->deleteJson('/api/v1/domains/603')
                ->assertForbidden();

            $this->withToken($ownerToken)
                ->deleteJson('/api/v1/domains/603')
                ->assertOk()
                ->assertJsonPath('message', 'Domain moved to trash');

            $this->assertDatabaseHas('domain_managers', ['domainid' => '603', 'bTrash' => true]);

            $this->withToken($ownerToken)
                ->postJson('/api/v1/domains/603/restore')
                ->assertOk()
                ->assertJsonPath('message', 'Domain restored');

            $this->assertDatabaseHas('domain_managers', ['domainid' => '603', 'bTrash' => false]);

            $this->withToken($ownerToken)
                ->deleteJson('/api/v1/domains/603')
                ->assertOk();

            $this->withToken($ownerToken)
                ->deleteJson('/api/v1/domains/603/permanent')
                ->assertOk()
                ->assertJsonPath('message', 'Domain permanently deleted');

            $this->assertDatabaseMissing('domain_managers', ['domainid' => '603']);
        } finally {
            config(['app.pro' => $previousPro]);
        }
    }

    public function test_api_post_creation_uses_the_shared_domain_write_policy_inside_its_transaction(): void
    {
        $owner = $this->makeUser();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'api-post-create-domain',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'owner_rights' => 8,
            'cDate' => now(),
        ]);
        $token = app(ApiTokenService::class)->issue(
            $owner,
            'user',
            ['posts.write'],
            'api-post-creator'
        );

        $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => 'api-post-create-domain',
                'post_title' => 'Created through shared access service',
                'post_content' => '<p>API content</p>',
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Post created')
            ->assertJsonPath('data.domain_id', 'api-post-create-domain');

        $post = DomainPost::query()->where('post_title', 'Created through shared access service')->firstOrFail();
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => 'api-post-create-domain',
            'isTrash' => false,
        ]);
    }

    public function test_api_post_management_matches_web_owner_and_admin_override_policy(): void
    {
        [$owner, $revisedAuthor, $firstPost, $secondPost] = $this->createPublicPosts();
        $admin = User::query()->create([
            'name' => 'post-admin-'.uniqid(),
            'alias_name' => 'post-admin-alias-'.uniqid(),
            'email' => 'post-admin-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'admin',
        ]);
        $firstPost->revised_author = $revisedAuthor->id;
        $firstPost->save();
        $secondPost->revised_author = $revisedAuthor->id;
        $secondPost->save();

        $ownerToken = app(ApiTokenService::class)->issue($owner, 'user', ['posts.write'], 'post-owner');
        $revisedToken = app(ApiTokenService::class)->issue($revisedAuthor, 'user', ['posts.write'], 'post-revised-author');
        $adminToken = app(ApiTokenService::class)->issue($admin, 'user', ['posts.write'], 'post-admin');

        $deleteFirst = '/api/v1/posts/'.$firstPost->id.'?groupid=public-api-comments';
        $deleteSecond = '/api/v1/posts/'.$secondPost->id.'?groupid=public-api-comments';

        $this->withToken($revisedToken)
            ->deleteJson($deleteFirst)
            ->assertForbidden();

        $this->withToken($ownerToken)
            ->deleteJson($deleteFirst)
            ->assertOk()
            ->assertJsonPath('message', 'Post association moved to trash');

        $previous = ConstantService::$adminHasAllRights;
        try {
            ConstantService::$adminHasAllRights = false;
            $this->withToken($adminToken)
                ->deleteJson($deleteSecond)
                ->assertForbidden();

            ConstantService::$adminHasAllRights = true;
            $this->withToken($adminToken)
                ->deleteJson($deleteSecond)
                ->assertOk()
                ->assertJsonPath('message', 'Post association moved to trash');
        } finally {
            ConstantService::$adminHasAllRights = $previous;
        }
    }

    public function test_api_comment_creation_rejects_a_parent_from_another_post(): void
    {
        [$owner, $commenter, $firstPost, $secondPost] = $this->createPublicPosts();
        $parent = $this->createComment($owner, $secondPost);

        $token = app(ApiTokenService::class)->issue(
            $commenter,
            'user',
            ['comments.write'],
            'comment-writer'
        );

        $this->withToken($token)
            ->postJson('/api/v1/comments', [
                'postid' => $firstPost->id,
                'comment_content' => 'Cross-post reply',
                'comment_parent' => $parent->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Parent comment must belong to the same post');

        self::assertDatabaseCount('domain_comments', 1);
    }

    public function test_api_comment_update_rejects_reparenting_to_another_post(): void
    {
        [$owner, $commenter, $firstPost, $secondPost] = $this->createPublicPosts();
        $comment = $this->createComment($commenter, $firstPost);
        $otherParent = $this->createComment($owner, $secondPost);

        $token = app(ApiTokenService::class)->issue(
            $commenter,
            'user',
            ['comments.write'],
            'comment-owner'
        );

        $this->withToken($token)
            ->patchJson('/api/v1/comments/'.$comment->id, [
                'comment_parent' => $otherParent->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Parent comment must belong to the same post');

        self::assertDatabaseHas('domain_comments', [
            'id' => $comment->id,
            'postid' => $firstPost->id,
            'comment_parent' => 0,
        ]);
    }

    public function test_api_comment_update_rejects_a_parent_that_is_its_descendant(): void
    {
        [$owner, $commenter, $post] = array_slice($this->createPublicPosts(), 0, 3);
        $parent = $this->createComment($commenter, $post);
        $child = $this->createComment($owner, $post);
        $child->comment_parent = $parent->id;
        $child->save();

        $token = app(ApiTokenService::class)->issue(
            $commenter,
            'user',
            ['comments.write'],
            'comment-cycle-check'
        );

        $this->withToken($token)
            ->patchJson('/api/v1/comments/'.$parent->id, [
                'comment_parent' => $child->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A comment cannot be nested beneath its own descendant');

        self::assertSame(0, (int) $parent->fresh()->comment_parent);
        self::assertSame((int) $parent->id, (int) $child->fresh()->comment_parent);
    }

    public function test_api_comment_moderation_uses_the_same_post_owner_authority_and_pending_transition_as_web(): void
    {
        [$owner, $commenter, $post] = array_slice($this->createPublicPosts(), 0, 3);
        $comment = $this->createComment($commenter, $post);
        $comment->comment_approved = DomainComment::STATUS_PENDING;
        $comment->save();
        $ownerToken = app(ApiTokenService::class)->issue(
            $owner,
            'user',
            ['comments.write'],
            'comment-moderator'
        );
        $commenterToken = app(ApiTokenService::class)->issue(
            $commenter,
            'user',
            ['comments.write'],
            'comment-author'
        );

        $this->withToken($commenterToken)
            ->patchJson('/api/v1/comments/'.$comment->id.'/approve')
            ->assertForbidden();

        $this->withToken($ownerToken)
            ->patchJson('/api/v1/comments/'.$comment->id.'/approve')
            ->assertOk()
            ->assertJsonPath('message', 'Comment approved');

        self::assertSame(DomainComment::STATUS_APPROVED, (int) $comment->fresh()->comment_approved);

        $pending = $this->createComment($commenter, $post);
        $pending->comment_approved = DomainComment::STATUS_PENDING;
        $pending->save();
        $this->withToken($ownerToken)
            ->patchJson('/api/v1/comments/'.$pending->id.'/reject')
            ->assertOk()
            ->assertJsonPath('message', 'Comment rejected');

        self::assertSame(DomainComment::STATUS_REJECTED, (int) $pending->fresh()->comment_approved);

        $this->withToken($ownerToken)
            ->patchJson('/api/v1/comments/'.$pending->id.'/approve')
            ->assertStatus(409);
    }

    public function test_api_post_updates_create_the_same_reconstructable_revision_history_as_web_edits(): void
    {
        [$owner, , $post] = array_slice($this->createPublicPosts(), 0, 3);
        $token = app(ApiTokenService::class)->issue(
            $owner,
            'user',
            ['posts.write'],
            'api-post-revision-writer'
        );

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$post->id, [
                'post_title' => 'Updated API title',
                'post_content' => '<p>Updated API content</p>',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Post updated');

        $this->assertDatabaseHas('post_reversions', [
            'postid' => $post->id,
            'version' => 0,
            'post_title' => 'First post',
            'base_content' => '<p>First post</p>',
        ]);
        $this->assertDatabaseHas('post_reversions', [
            'postid' => $post->id,
            'version' => 1,
            'post_title' => 'Updated API title',
        ]);

        $this->assertDatabaseHas('domain_posts', [
            'id' => $post->id,
            'post_title' => 'Updated API title',
            'post_content' => '<p>Updated API content</p>',
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$post->id, [
                'post_title' => 'Title-only API revision',
            ])
            ->assertOk();

        $this->assertDatabaseHas('post_reversions', [
            'postid' => $post->id,
            'version' => 2,
            'post_title' => 'Title-only API revision',
            'base_content' => '<p>Updated API content</p>',
        ]);
    }

    public function test_api_post_edit_is_rejected_when_all_domain_paths_are_trashed(): void
    {
        [$owner, , $post] = $this->createPublicPosts();
        DomainManager::query()->where('domainid', 'public-api-comments')->update(['bTrash' => true]);
        $token = app(ApiTokenService::class)->issue($owner, 'user', ['posts.write'], 'inactive-domain-post-edit');

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$post->id, [
                'post_title' => 'Must remain unchanged',
                'post_content' => '<p>Must remain unchanged</p>',
            ])
            ->assertStatus(409);

        self::assertSame('First post', $post->fresh()->post_title);
        self::assertSame('<p>First post</p>', $post->fresh()->post_content);
    }

    public function test_api_comment_edits_and_deletion_are_rejected_when_post_has_no_active_domain_path(): void
    {
        [$owner, $commenter, $post] = array_slice($this->createPublicPosts(), 0, 3);
        $editable = $this->createComment($commenter, $post);
        $deletable = $this->createComment($commenter, $post);
        $token = app(ApiTokenService::class)->issue(
            $commenter,
            'user',
            ['comments.write'],
            'inactive-domain-comment-writer'
        );

        DomainManager::query()
            ->where('domainid', 'public-api-comments')
            ->update(['bTrash' => true]);

        $this->withToken($token)
            ->patchJson('/api/v1/comments/'.$editable->id, [
                'comment_content' => 'Must remain unchanged',
            ])
            ->assertNotFound();

        $this->withToken($token)
            ->deleteJson('/api/v1/comments/'.$deletable->id)
            ->assertNotFound();

        self::assertSame('Existing comment', $editable->fresh()->comment_content);
        self::assertDatabaseHas('domain_comments', ['id' => $deletable->id]);
    }

    private function createPublicPosts(): array
    {
        $owner = $this->makeUser();
        $commenter = $this->makeUser();

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'public-api-comments',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'any_user_rights' => 4,
            'cDate' => now(),
        ]);

        $firstPost = $this->createPost($owner, 'First post');
        $secondPost = $this->createPost($owner, 'Second post');

        foreach ([$firstPost, $secondPost] as $post) {
            DomainPostId::query()->create([
                'postid' => $post->id,
                'groupid' => 'public-api-comments',
                'lang' => 1,
                'guserid' => $owner->id,
                'gDate' => now(),
                'isTrash' => false,
            ]);
        }

        return [$owner, $commenter, $firstPost, $secondPost];
    }

    private function createPost(User $author, string $title): DomainPost
    {
        return DomainPost::query()->create([
            'post_title' => $title,
            'post_author' => $author->id,
            'revised_author' => $author->id,
            'post_content' => '<p>'.$title.'</p>',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5($title),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);
    }

    private function createComment(User $author, DomainPost $post): DomainComment
    {
        return DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Existing comment',
            'comment_parent' => 0,
            'userid' => $author->id,
            'post_version' => 0,
            'comment_approved' => 1,
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'api-auth-'.uniqid(),
            'alias_name' => 'api-auth-alias-'.uniqid(),
            'email' => 'api-auth-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
