<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Post;

use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\DomainComment;
use App\Models\PostReversion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PostAuthorizationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createPost(User $author, string $groupId = 'group-a', bool $trashed = false): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'Original title',
            'post_author' => $author->id,
            'post_content' => '<p>Original content</p>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Original content'),
            'post_status' => 0,
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $groupId,
            'lang' => 1,
            'guserid' => $author->id,
            'gDate' => now(),
            'isTrash' => $trashed,
        ]);

        return $post;
    }

    public function test_unrelated_user_cannot_open_another_users_post_editor(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();
        $post = $this->createPost($author);

        $this->actingAs($outsider)
            ->get(route('post.edit', ['groupid' => 'group-a', 'pid' => $post->id]))
            ->assertForbidden();
    }

    public function test_unrelated_user_cannot_update_another_users_post(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();
        $post = $this->createPost($author);

        $this->actingAs($outsider)
            ->post(route('post.update'), [
                'postid' => $post->id,
                'groupid' => 'group-a',
                'title' => 'Tampered title',
                'content' => '<p>Tampered content</p>',
            ])
            ->assertForbidden();

        self::assertDatabaseHas('domain_posts', [
            'id' => $post->id,
            'post_title' => 'Original title',
            'post_content' => '<p>Original content</p>',
        ]);
    }

    public function test_unrelated_user_cannot_trash_another_users_post(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();
        $post = $this->createPost($author);

        $this->actingAs($outsider)
            ->patch(route('post.trash', ['groupid' => 'group-a', 'pid' => $post->id]))
            ->assertForbidden();

        self::assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => 'group-a',
            'isTrash' => 0,
        ]);
    }

    public function test_post_creation_requires_directory_write_permission(): void
    {
        $user = User::factory()->create();
        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'restricted-domain',
            'm_type' => 'c',
            'any_user_rights' => 0,
            'cDate' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('post.store'), [
                'groupid' => 'restricted-domain',
                'title' => 'Unauthorized post',
                'content' => '<p>Must not persist</p>',
            ])
            ->assertForbidden();

        self::assertDatabaseMissing('domain_posts', [
            'post_title' => 'Unauthorized post',
        ]);
    }

    public function test_user_with_directory_write_permission_can_create_a_post(): void
    {
        $user = User::factory()->create();
        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'writable-domain',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('post.store'), [
                'groupid' => 'writable-domain',
                'title' => 'Authorized post',
                'content' => '<p>Allowed content</p>',
            ])
            ->assertRedirect();

        $post = DomainPost::query()->where('post_title', 'Authorized post')->first();
        self::assertNotNull($post);
        self::assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => 'writable-domain',
            'guserid' => $user->id,
        ]);
    }

    public function test_permanent_delete_removes_only_trashed_mapping_while_another_group_has_an_active_mapping(): void
    {
        $author = User::factory()->create();
        $post = $this->createPost($author, 'archived-group', true);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'active-group',
            'lang' => 1,
            'guserid' => $author->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        $this->actingAs($author)
            ->delete(route('post.destroy', ['groupid' => 'archived-group', 'pid' => $post->id]))
            ->assertRedirect(route('home'));

        self::assertDatabaseHas('domain_posts', ['id' => $post->id]);
        self::assertDatabaseMissing('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => 'archived-group',
        ]);
        self::assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => 'active-group',
            'isTrash' => 0,
        ]);
    }
    public function test_unrelated_user_cannot_read_another_users_revision_diff(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();
        $post = $this->createPost($author);
        $reversion = PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $author->id,
            'post_title' => 'Original title',
            'version' => 1,
            'base_content' => '<p>Original content</p>',
            'ip' => '127.0.0.1',
            'updated_at' => now(),
            'md5code' => md5('Original content'),
        ]);

        $this->actingAs($outsider)
            ->get(route('post.reversion-diff', ['reversionId' => $reversion->id]))
            ->assertForbidden();
    }

    public function test_comment_cannot_use_an_unrelated_domain_to_bypass_post_comment_rights(): void
    {
        $author = User::factory()->create();
        $commenter = User::factory()->create();
        $post = $this->createPost($author, 'group-a');

        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'group-b',
            'm_type' => 'c',
            'any_user_rights' => 255,
            'cDate' => now(),
        ]);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => 'group-b',
                'comment_postid' => $post->id,
                'comment_content' => 'Cross-domain comment attempt',
            ])
            ->assertNotFound();

        self::assertDatabaseCount('domain_comments', 0);
    }

    public function test_comment_parent_must_belong_to_the_same_post(): void
    {
        $author = User::factory()->create();
        $commenter = User::factory()->create();
        $post = $this->createPost($author, 'group-a');
        $otherPost = $this->createPost($author, 'group-a');
        DomainManager::query()->create([
            'userid' => $author->id,
            'domainid' => 'group-a',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'any_user_rights' => 0,
            'cDate' => now(),
        ]);

        $parent = DomainComment::query()->create([
            'postid' => $otherPost->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Parent on another post',
            'comment_parent' => 0,
            'userid' => $author->id,
            'post_version' => 0,
        ]);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => 'group-a',
                'comment_postid' => $post->id,
                'comment_parent' => $parent->id,
                'comment_content' => 'Cross-post reply attempt',
            ])
            ->assertUnprocessable();

        self::assertDatabaseCount('domain_comments', 1);
    }

}
