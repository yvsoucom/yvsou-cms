<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\DomainComment;
use App\Models\PostReversion;
use App\Models\User;
use App\Services\LocaleService;
use App\Services\ReversionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class PostWorkflowAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->withoutVite();
    }

    public function test_only_users_with_domain_write_permission_can_open_or_create_posts(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $writer = User::factory()->create(['role' => 'user']);
        $reader = User::factory()->create(['role' => 'user']);

        $this->actingAs($reader)
            ->get(route('post.create', ['groupid' => $groupId]))
            ->assertForbidden();

        $this->actingAs($reader)
            ->post(route('post.store'), [
                'groupid' => $groupId,
                'title' => 'Unauthorized',
                'content' => '<p>Not allowed</p>',
            ])->assertForbidden();

        $this->withoutVite();

        $this->actingAs($writer)
            ->get(route('post.create', ['groupid' => $groupId]))
            ->assertForbidden();

        $this->assertDatabaseCount('domain_posts', 0);
    }

    public function test_directory_write_permission_cannot_create_posts_in_a_trashed_domain(): void
    {
        [, $groupId] = $this->makeGroup([
            'any_user_rights' => 8,
            'bTrash' => true,
        ]);
        $writer = User::factory()->create(['role' => 'user']);

        $this->actingAs($writer)
            ->get(route('post.create', ['groupid' => $groupId]))
            ->assertNotFound();

        $this->post(route('post.store'), [
            'groupid' => $groupId,
            'title' => 'Must not be created',
            'content' => '<p>Trashed domain</p>',
        ])->assertNotFound();

        $this->assertDatabaseCount('domain_posts', 0);
        $this->assertDatabaseCount('domain_post_ids', 0);
    }

    public function test_domain_writer_can_create_a_sanitized_post_and_domain_mapping(): void
    {
        [, $groupId] = $this->makeGroup(['any_user_rights' => 8]);
        $writer = User::factory()->create(['role' => 'user']);

        $this->actingAs($writer)
            ->get(route('post.create', ['groupid' => $groupId]))
            ->assertOk();

        $this->post(route('post.store'), [
                'groupid' => $groupId,
                'title' => '<script>alert(1)</script>Safe title',
                'content' => '<p>Safe content</p><script>alert(1)</script>',
            ])
            ->assertRedirect();

        $post = DomainPost::query()->firstOrFail();
        self::assertNotNull($post->updated_at, 'New posts need an edit timestamp for optimistic concurrency checks.');
        self::assertStringNotContainsString('<script', $post->post_title);
        self::assertStringNotContainsString('<script', $post->post_content);
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => $groupId,
            'guserid' => $writer->id,
            'lang' => app(LocaleService::class)->getcurlang(),
            'isTrash' => 0,
        ]);
    }

    public function test_non_owner_cannot_edit_a_post_or_change_its_lifecycle(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($other)
            ->get(route('post.edit', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertForbidden();

        $this->post(route('post.update'), [
            'groupid' => $groupId,
            'postid' => $post->id,
            'title' => 'Tampered',
            'content' => '<p>Tampered</p>',
        ])->assertForbidden();

        $this->patch(route('post.trash', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertForbidden();

        self::assertSame('Original title', $post->fresh()->post_title);
        self::assertFalse(DomainPostId::isTrashedFor($post->id, $groupId));
    }

    public function test_web_edit_and_revision_restore_are_rejected_after_post_trash(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $revision = PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => $post->post_title,
            'version' => 0,
            'base_content' => $post->post_content,
            'diff' => null,
            'ip' => '127.0.0.1',
        ]);

        $post->update(['post_status' => 2]);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'Must not edit trashed post',
                'content' => '<p>Changed content</p>',
            ])
            ->assertStatus(409);

        $this->actingAs($owner)
            ->post('/post/restore/'.$revision->id)
            ->assertStatus(409);

        self::assertSame('Original title', $post->fresh()->post_title);
        self::assertSame('<p>Original body</p>', $post->fresh()->post_content);
        self::assertSame(2, (int) $post->fresh()->post_status);
        $this->assertDatabaseCount('post_reversions', 1);
    }

    public function test_no_change_edit_returns_without_leaving_a_database_transaction_open(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId, '<p>Original body</p>');

        $transactionLevelBeforeRequest = DB::transactionLevel();

        $this->actingAs($owner)
            ->from(route('post.edit', ['groupid' => $groupId, 'pid' => $post->id]))
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => $post->post_title,
                'content' => $post->post_content,
            ])
            ->assertRedirect(route('post.edit', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertSessionHas('info', 'No changes detected.');

        self::assertSame($transactionLevelBeforeRequest, DB::transactionLevel());
        $this->assertDatabaseCount('post_reversions', 0);
    }

    public function test_stale_post_editor_submission_is_rejected_instead_of_overwriting_newer_content(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId, '<p>Original body</p>');
        $openedAt = $post->updated_at->format('Y-m-d H:i:s.u');

        $post->update([
            'post_title' => 'Changed elsewhere',
            'post_content' => '<p>Newer content</p>',
            'updated_at' => now()->addSecond(),
        ]);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'expected_updated_at' => $openedAt,
                'title' => 'Stale title',
                'content' => '<p>Stale content</p>',
            ])
            ->assertStatus(409);

        self::assertSame('Changed elsewhere', $post->fresh()->post_title);
        self::assertSame('<p>Newer content</p>', $post->fresh()->post_content);
        $this->assertDatabaseCount('post_reversions', 0);
    }

    public function test_title_only_edit_is_saved_and_can_be_reconstructed_from_revision_history(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId, '<p>Original body</p>');

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'New title only',
                'content' => '<p>Original body</p>',
            ])
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));

        $this->assertDatabaseHas('post_reversions', [
            'postid' => $post->id,
            'version' => 0,
            'base_content' => '<p>Original body</p>',
        ]);
        $this->assertDatabaseHas('post_reversions', [
            'postid' => $post->id,
            'version' => 1,
            'base_content' => '<p>Original body</p>',
            'diff' => null,
        ]);

        self::assertSame(
            '<p>Original body</p>',
            app(ReversionService::class)->reconstructHtmlPostVersion($post->id, 1)
        );
        self::assertSame('New title only', $post->fresh()->post_title);
    }

    public function test_restoring_an_older_revision_appends_a_new_version_without_reusing_version_numbers(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId, '<p>Version zero</p>');

        $this->actingAs($owner)->post(route('post.update'), [
            'groupid' => $groupId,
            'postid' => $post->id,
            'title' => 'Title one',
            'content' => '<p>Version zero</p>',
        ]);
        $versionOne = PostReversion::query()
            ->where('postid', $post->id)
            ->where('version', 1)
            ->firstOrFail();

        $this->post(route('post.update'), [
            'groupid' => $groupId,
            'postid' => $post->id,
            'title' => 'Title two',
            'content' => '<p>Version two</p>',
        ]);

        $this->post('/post/restore/' . $versionOne->id)
            ->assertOk()
            ->assertJson(['success' => true]);

        self::assertSame(3, (int) PostReversion::query()->where('postid', $post->id)->max('version'));
        self::assertSame('Title one', $post->fresh()->post_title);
        self::assertSame('<p>Version zero</p>', $post->fresh()->post_content);
    }

    public function test_post_update_appends_after_an_existing_version_zero_without_duplicate_baseline(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => $post->post_title,
            'version' => 0,
            'base_content' => $post->post_content,
            'diff' => null,
            'ip' => '127.0.0.1',
        ]);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'Updated after existing baseline',
                'content' => $post->post_content,
            ])
            ->assertRedirect();

        self::assertSame(
            [0, 1],
            PostReversion::query()
                ->where('postid', $post->id)
                ->orderBy('version')
                ->pluck('version')
                ->map(fn ($version) => (int) $version)
                ->all()
        );
        self::assertSame('Updated after existing baseline', $post->fresh()->post_title);
    }

    public function test_database_rejects_duplicate_revision_numbers_for_the_same_post(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => 'Base revision',
            'version' => 0,
            'base_content' => $post->post_content,
            'diff' => null,
            'ip' => '127.0.0.1',
        ]);

        $this->expectException(QueryException::class);

        PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => 'Duplicate base revision',
            'version' => 0,
            'base_content' => $post->post_content,
            'diff' => null,
            'ip' => '127.0.0.1',
        ]);
    }

    public function test_comment_records_the_latest_revision_while_serializing_with_post_edits(): void
    {
        Notification::fake();
        [$owner, $groupId] = $this->makeGroup(['any_user_rights' => 4]);
        $post = $this->makePost($owner, $groupId, '<p>Original body</p>');

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'Revised title',
                'content' => '<p>Original body</p>',
            ])
            ->assertRedirect();

        $latestVersion = (int) PostReversion::query()
            ->where('postid', $post->id)
            ->max('version');
        self::assertSame(1, $latestVersion);

        $commenter = User::factory()->create(['role' => 'user']);
        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => $groupId,
                'comment_postid' => $post->id,
                'comment_content' => 'Comment on the latest revision',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('domain_comments', [
            'postid' => $post->id,
            'userid' => $commenter->id,
            'post_version' => $latestVersion,
            'comment_content' => 'Comment on the latest revision',
        ]);
    }

    public function test_comment_submission_is_rejected_when_its_post_association_is_trashed(): void
    {
        Notification::fake();
        [, $groupId] = $this->makeGroup(['any_user_rights' => 4]);
        $post = $this->makePost(User::factory()->create(['role' => 'user']), $groupId);
        DomainPostId::query()
            ->where('postid', $post->id)
            ->where('groupid', $groupId)
            ->update(['isTrash' => true]);
        $commenter = User::factory()->create(['role' => 'user']);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => $groupId,
                'comment_postid' => $post->id,
                'comment_content' => 'Must not be attached to a trashed association',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('domain_comments', 0);
    }

    public function test_comment_submission_requires_a_real_post_group_mapping_and_same_post_parent(): void
    {
        Notification::fake();
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $otherPost = $this->makePost($owner, $groupId, '<p>Other post</p>');
        $parent = DomainComment::query()->create([
            'postid' => $otherPost->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Parent on another post',
            'comment_parent' => 0,
            'userid' => $owner->id,
            'post_version' => 0,
        ]);
        $commenter = User::factory()->create(['role' => 'user']);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => 'unrelated-group',
                'comment_postid' => $post->id,
                'comment_content' => 'Cross-domain comment',
            ])->assertNotFound();

        $this->post(route('post.commentstore'), [
            'groupid' => $groupId,
            'comment_postid' => $post->id,
            'comment_parent' => $parent->id,
            'comment_content' => 'Cross-post reply',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('domain_comments', 1);
    }

    public function test_authorized_user_comment_is_sanitized_before_storage_and_rendering(): void
    {
        Notification::fake();
        [$owner, $groupId] = $this->makeGroup(['any_user_rights' => 4]);
        $post = $this->makePost($owner, $groupId);
        $commenter = User::factory()->create(['role' => 'user']);
        $payload = '<script>alert(1)</script>hello';

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => $groupId,
                'comment_postid' => $post->id,
                'comment_content' => $payload,
            ])
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));

        $comment = DomainComment::query()->firstOrFail();
        self::assertSame('hello', $comment->comment_content, 'Web and API comment creation must use the same HTML sanitization.');
        self::assertSame(DomainComment::STATUS_PENDING, $comment->comment_approved);

        $this->get(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertDontSee('&lt;script&gt;alert(1)&lt;/script&gt;hello', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->actingAs($owner)
            ->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('hello');

        $this->patch(route('post.comments.approve', [
            'groupid' => $groupId,
            'pid' => $post->id,
            'commentid' => $comment->id,
        ]))->assertRedirect(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]));

        $this->get(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('hello')
            ->assertDontSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_post_owner_can_approve_and_reject_pending_comments(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $commenter = User::factory()->create(['role' => 'user']);

        $approvedComment = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Approve this comment',
            'comment_parent' => 0,
            'userid' => $commenter->id,
            'comment_approved' => DomainComment::STATUS_PENDING,
        ]);
        $rejectedComment = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Reject this comment',
            'comment_parent' => 0,
            'userid' => $commenter->id,
            'comment_approved' => DomainComment::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('Approve this comment')
            ->assertSee('Reject this comment');

        $this->patch(route('post.comments.approve', [
            'groupid' => $groupId,
            'pid' => $post->id,
            'commentid' => $approvedComment->id,
        ]))->assertRedirect();

        $this->patch(route('post.comments.reject', [
            'groupid' => $groupId,
            'pid' => $post->id,
            'commentid' => $rejectedComment->id,
        ]))->assertRedirect();

        self::assertSame(DomainComment::STATUS_APPROVED, (int) $approvedComment->fresh()->comment_approved);
        self::assertSame(DomainComment::STATUS_REJECTED, (int) $rejectedComment->fresh()->comment_approved);

        $this->get(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('Approve this comment')
            ->assertDontSee('Reject this comment');

        $this->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('There are no comments awaiting moderation.');
    }

    public function test_only_post_managers_can_moderate_comments_and_comments_must_match_the_post(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $otherUser = User::factory()->create(['role' => 'user']);
        $comment = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Pending comment',
            'comment_parent' => 0,
            'userid' => $otherUser->id,
            'comment_approved' => DomainComment::STATUS_PENDING,
        ]);

        $this->actingAs($otherUser)
            ->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertForbidden();

        $this->patch(route('post.comments.approve', [
            'groupid' => $groupId,
            'pid' => $post->id,
            'commentid' => $comment->id,
        ]))->assertForbidden();

        $this->actingAs($owner)
            ->get(route('post.comments.moderation', ['groupid' => 'wrong-group', 'pid' => $post->id]))
            ->assertNotFound();

        $this->patch(route('post.comments.reject', [
            'groupid' => $groupId,
            'pid' => $post->id,
            'commentid' => $comment->id + 1000,
        ]))->assertNotFound();

        self::assertSame(DomainComment::STATUS_PENDING, (int) $comment->fresh()->comment_approved);
    }

    public function test_comment_moderation_respects_the_independent_global_post_workflow_status(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $commenter = User::factory()->create(['role' => 'user']);
        $comment = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Pending comment on post moved to API trash',
            'comment_parent' => 0,
            'userid' => $commenter->id,
            'comment_approved' => DomainComment::STATUS_PENDING,
        ]);

        // Association trash is independent of global workflow status. This
        // verifies that a non-published global status still blocks moderation.
        $post->update(['post_status' => 2]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\PostCommentService::class)->moderate(
            $owner,
            $groupId,
            (int) $post->id,
            (int) $comment->id,
            DomainComment::STATUS_APPROVED,
        );
    }

    public function test_comment_moderation_is_blocked_when_its_domain_or_post_association_is_trashed(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $commenter = User::factory()->create(['role' => 'user']);
        $comment = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Lifecycle pending comment',
            'comment_parent' => 0,
            'userid' => $commenter->id,
            'comment_approved' => DomainComment::STATUS_PENDING,
        ]);

        DomainManager::query()->where('domainid', $groupId)->update(['bTrash' => true]);
        $this->actingAs($owner)
            ->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertNotFound();
        $this->patch(route('post.comments.approve', [
            'groupid' => $groupId, 'pid' => $post->id, 'commentid' => $comment->id,
        ]))->assertNotFound();

        DomainManager::query()->where('domainid', $groupId)->update(['bTrash' => false]);
        DomainPostId::query()->where('postid', $post->id)->update(['isTrash' => true]);
        $this->get(route('post.comments.moderation', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertNotFound();

        self::assertSame(DomainComment::STATUS_PENDING, (int) $comment->fresh()->comment_approved);
    }

    public function test_trash_restore_and_permanent_delete_require_the_exact_post_group_mapping(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->patch(route('post.trash', ['groupid' => 'wrong-group', 'pid' => $post->id]))
            ->assertNotFound();

        $this->patch(route('post.trash', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));
        self::assertTrue(DomainPostId::isTrashedFor($post->id, $groupId));
        self::assertSame(0, (int) $post->fresh()->post_status);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'Must not edit trashed association',
                'content' => '<p>Changed content</p>',
            ])
            ->assertStatus(409);

        $this->actingAs($owner)
            ->get(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('post-delete-' . $post->id);

        $this->patch(route('post.untrash', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect();
        self::assertFalse(DomainPostId::isTrashedFor($post->id, $groupId));
        self::assertSame(0, (int) $post->fresh()->post_status);

        $this->delete(route('post.destroy', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertStatus(409);

        $this->patch(route('post.trash', ['groupid' => $groupId, 'pid' => $post->id]));
        $this->delete(route('post.destroy', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('domain_post_ids', ['postid' => $post->id]);
    }

    public function test_copy_and_move_require_destination_write_permission_and_reject_duplicate_associations(): void
    {
        [$owner, $sourceGroup] = $this->makeGroup();
        [, $targetGroup] = $this->makeGroup(['any_user_rights' => 8]);
        $post = $this->makePost($owner, $sourceGroup);

        $this->actingAs($owner)
            ->patch(route('post.copygroupupdate', ['groupid' => $sourceGroup, 'pid' => $post->id]), [
                'groupid' => $sourceGroup,
                'pid' => $post->id,
                'desgroupid' => $targetGroup,
            ])
            ->assertRedirect(route('post.index', ['groupid' => $targetGroup, 'pid' => $post->id]));

        $this->patch(route('post.copygroupupdate', ['groupid' => $sourceGroup, 'pid' => $post->id]), [
            'groupid' => $sourceGroup,
            'pid' => $post->id,
            'desgroupid' => $targetGroup,
        ])->assertStatus(409);

        self::assertSame(2, DomainPostId::query()->where('postid', $post->id)->count());

        $this->patch(route('post.movegroupupdate', ['groupid' => $sourceGroup, 'pid' => $post->id]), [
            'groupid' => $sourceGroup,
            'pid' => $post->id,
            'desgroupid' => $targetGroup,
        ])->assertStatus(409);
    }

    public function test_database_rejects_duplicate_post_domain_associations(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->expectException(QueryException::class);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $groupId,
            'lang' => 30,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);
    }

    public function test_post_language_move_rejects_unconfigured_language_ids(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->patch(route('post.movelangupdate', ['groupid' => $groupId, 'pid' => $post->id]), [
                'groupid' => $groupId,
                'pid' => $post->id,
                'language' => 999999,
            ])->assertStatus(422);

        self::assertSame(30, (int) DomainPostId::query()->where('postid', $post->id)->value('lang'));
    }

    public function test_post_language_change_uses_the_shared_association_service_and_requires_post_management(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $languageIds = array_map(
            'intval',
            array_column((new LocaleService())->getlangIdSet(), 'langid')
        );
        self::assertNotEmpty($languageIds);
        $targetLanguage = $languageIds[0];

        $this->actingAs($owner)
            ->patch(route('post.movelangupdate', ['groupid' => $groupId, 'pid' => $post->id]), [
                'groupid' => $groupId,
                'pid' => $post->id,
                'language' => $targetLanguage,
            ])
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));

        self::assertSame(
            $targetLanguage,
            (int) DomainPostId::query()->where('postid', $post->id)->where('groupid', $groupId)->value('lang')
        );

        $other = User::factory()->create(['role' => 'user']);
        $this->actingAs($other)
            ->patch(route('post.movelangupdate', ['groupid' => $groupId, 'pid' => $post->id]), [
                'groupid' => $groupId,
                'pid' => $post->id,
                'language' => $targetLanguage,
            ])
            ->assertForbidden();
    }

    public function test_guest_cannot_open_post_creation_or_submit_comments(): void
    {
        $this->get(route('post.create', ['groupid' => 'root.123']))
            ->assertRedirect(route('login'));

        $this->post(route('post.commentstore'), [
            'groupid' => 'root.123',
            'comment_postid' => 123,
            'comment_content' => 'Guest comment',
        ])->assertRedirect(route('login'));
    }

    public function test_revision_history_and_restore_are_restricted_to_the_post_owner(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => $post->post_title,
            'version' => 0,
            'base_content' => $post->post_content,
            'diff' => null,
            'ip' => '127.0.0.1',
            'md5code' => $post->md5code,
        ]);
        $revision = PostReversion::query()->firstOrFail();
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($other)
            ->get('/post/' . $post->id . '/reversions-json')
            ->assertForbidden();

        $this->post('/post/restore/' . $revision->id)
            ->assertForbidden();

        $this->get(route('post.reversion-diff', ['reversionId' => $revision->id]))
            ->assertForbidden();
    }

    public function test_lifecycle_and_audit_actions_reject_unrelated_group_ids(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->patch(route('post.auditcheck', ['groupid' => 'unrelated-group', 'pid' => $post->id]))
            ->assertNotFound();

        $this->patch(route('post.audituncheck', ['groupid' => 'unrelated-group', 'pid' => $post->id]))
            ->assertNotFound();

        $this->patch(route('post.untrash', ['groupid' => 'unrelated-group', 'pid' => $post->id]))
            ->assertNotFound();

        self::assertSame(0, (int) $post->fresh()->post_status);
    }

    public function test_copy_and_move_reject_destinations_without_write_permission(): void
    {
        [$owner, $sourceGroup] = $this->makeGroup();
        [, $restrictedTarget] = $this->makeGroup(['any_user_rights' => 4]);
        $post = $this->makePost($owner, $sourceGroup);

        $this->actingAs($owner)
            ->patch(route('post.copygroupupdate', ['groupid' => $sourceGroup, 'pid' => $post->id]), [
                'groupid' => $sourceGroup,
                'pid' => $post->id,
                'desgroupid' => $restrictedTarget,
            ])->assertForbidden();

        $this->patch(route('post.movegroupupdate', ['groupid' => $sourceGroup, 'pid' => $post->id]), [
            'groupid' => $sourceGroup,
            'pid' => $post->id,
            'desgroupid' => $restrictedTarget,
        ])->assertForbidden();

        self::assertSame(1, DomainPostId::query()->where('postid', $post->id)->count());
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => $sourceGroup,
        ]);
    }

    public function test_local_post_creation_editor_uses_the_authorized_domain_write_gate(): void
    {
        $this->withoutVite();
        [, $groupId] = $this->makeGroup(['any_user_rights' => 8]);
        $writer = User::factory()->create(['role' => 'user']);

        $this->actingAs($writer)
            ->get(route('post.localcreate', ['groupid' => $groupId]))
            ->assertOk()
            ->assertViewIs('post.create_local')
            ->assertViewHas('groupid', $groupId);
    }

    public function test_post_owner_can_open_the_local_editor_for_an_existing_post(): void
    {
        $this->withoutVite();
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->get(route('post.localedit', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertViewIs('post.edit_local')
            ->assertViewHas('groupid', $groupId)
            ->assertSee(route('post.update'), false)
            ->assertSee('name="local_file"', false);
    }

    public function test_local_post_creation_persists_the_local_file_reference(): void
    {
        [, $groupId] = $this->makeGroup(['any_user_rights' => 8]);
        $writer = User::factory()->create(['role' => 'user']);

        $this->actingAs($writer)
            ->post(route('post.localstore'), [
                'groupid' => $groupId,
                'title' => 'Local reference post',
                'content' => '<p>Local reference content</p>',
                'local_file' => 'C:\\Shared\\reference.pdf',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('domain_posts', [
            'post_title' => 'Local reference post',
            'local_file' => 'C:\\Shared\\reference.pdf',
        ]);
    }

    public function test_local_file_reference_can_be_updated_without_changing_post_content(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => $post->post_title,
                'content' => $post->post_content,
                'local_file' => '\\\\NAS\\\\share\\\\reference.pdf',
            ])
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));

        $this->assertDatabaseHas('domain_posts', [
            'id' => $post->id,
            'local_file' => '\\\\NAS\\\\share\\\\reference.pdf',
        ]);
    }

    public function test_post_owner_can_transition_a_post_into_and_out_of_audit_status(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->patch(route('post.auditcheck', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));
        self::assertSame(1, (int) $post->fresh()->post_status);

        $this->patch(route('post.audituncheck', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));
        self::assertSame(0, (int) $post->fresh()->post_status);
    }

    public function test_audit_status_changes_are_rejected_after_the_post_is_trashed(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $post->update(['post_status' => 2]);

        $this->actingAs($owner)
            ->patch(route('post.auditcheck', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertStatus(409);

        $this->patch(route('post.audituncheck', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertStatus(409);

        self::assertSame(2, (int) $post->fresh()->post_status);
    }

    public function test_authorized_commenter_can_reply_to_a_comment_on_the_same_post(): void
    {
        Notification::fake();
        [$owner, $groupId] = $this->makeGroup(['any_user_rights' => 4]);
        $post = $this->makePost($owner, $groupId);
        $parent = DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Parent comment',
            'comment_parent' => 0,
            'userid' => $owner->id,
            'post_version' => 0,
        ]);
        $commenter = User::factory()->create(['role' => 'user']);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => $groupId,
                'comment_postid' => $post->id,
                'comment_parent' => $parent->id,
                'comment_content' => 'A valid reply',
            ])
            ->assertRedirect(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]));

        $this->assertDatabaseHas('domain_comments', [
            'postid' => $post->id,
            'comment_parent' => $parent->id,
            'userid' => $commenter->id,
            'comment_content' => 'A valid reply',
        ]);
    }
    public function test_local_post_creation_persists_the_optional_file_reference(): void
    {
        [, $groupId] = $this->makeGroup(['any_user_rights' => 8]);
        $writer = User::factory()->create(['role' => 'user']);

        $this->actingAs($writer)
            ->post(route('post.localstore'), [
                'groupid' => $groupId,
                'title' => 'Local reference post',
                'content' => '<p>Local reference content</p>',
                'local_file' => 'C:\\Shared\\report.pdf',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('domain_posts', [
            'post_title' => 'Local reference post',
            'local_file' => 'C:\\Shared\\report.pdf',
        ]);
    }

    public function test_local_post_editor_updates_the_file_reference_without_losing_post_content(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $post->update(['local_file' => 'C:\\Shared\\old.pdf']);

        $this->actingAs($owner)
            ->get(route('post.localedit', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertViewIs('post.edit_local');

        $this->post(route('post.update'), [
            'groupid' => $groupId,
            'postid' => $post->id,
            'title' => $post->post_title,
            'content' => $post->post_content,
            'local_file' => 'C:\\Shared\\new.pdf',
        ])->assertRedirect();

        self::assertSame('C:\\Shared\\new.pdf', $post->fresh()->local_file);
        self::assertSame('<p>Original body</p>', $post->fresh()->post_content);
    }

    public function test_post_lifecycle_serializes_all_domain_associations_before_permanent_deletion(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $secondGroup = $groupId . '.child';

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $secondGroup,
            'lang' => 30,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        $this->actingAs($owner)
            ->patch(route('post.trash', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect();

        self::assertSame(0, (int) $post->fresh()->post_status);
        self::assertTrue(DomainPostId::isTrashedFor($post->id, $groupId));

        $this->patch(route('post.trash', ['groupid' => $secondGroup, 'pid' => $post->id]))
            ->assertRedirect();

        self::assertSame(0, (int) $post->fresh()->post_status);

        $this->patch(route('post.untrash', ['groupid' => $secondGroup, 'pid' => $post->id]))
            ->assertRedirect();

        self::assertSame(0, (int) $post->fresh()->post_status);

        $this->patch(route('post.trash', ['groupid' => $secondGroup, 'pid' => $post->id]))
            ->assertRedirect();

        $this->delete(route('post.destroy', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $post->id,
            'groupid' => $secondGroup,
            'isTrash' => 1,
        ]);

        $this->delete(route('post.destroy', ['groupid' => $secondGroup, 'pid' => $post->id]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('domain_post_ids', ['postid' => $post->id]);
        $this->assertDatabaseMissing('post_reversions', ['postid' => $post->id]);
    }

    public function test_post_trash_and_permanent_delete_use_shared_confirmation_dialogs(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);

        $this->actingAs($owner)
            ->get(route('post.index', ['groupid' => $groupId, 'pid' => $post->id]))
            ->assertOk()
            ->assertSee('post-trash-' . $post->id)
            ->assertSee('aria-label="Post information"', false)
            ->assertSee('role="region"', false)
            ->assertSee(route('post.trash', ['groupid' => $groupId, 'pid' => $post->id]), false)
            ->assertSee('Are you sure you want to trash this post?')
            ->assertSee('role="dialog"', false)
            ->assertDontSee('onsubmit="return confirm', false);

        $post->update(['post_status' => 2]);
        DomainPostId::query()
            ->where('postid', $post->id)
            ->where('groupid', $groupId)
            ->update(['isTrash' => true]);

        $html = view('post.page', [
            'domain_links' => '',
            'post_title' => $post->post_title,
            'pid' => $post->id,
            'groupid' => $groupId,
            'post' => $post->fresh(),
            'author_by' => 'Test author',
            'content' => $post->post_content,
        ])->render();

        self::assertStringContainsString('post-delete-' . $post->id, $html);
        self::assertStringContainsString(route('post.destroy', ['groupid' => $groupId, 'pid' => $post->id]), $html);
        self::assertStringContainsString('Are you sure you want to permanently delete this post?', $html);
        self::assertStringContainsString('value="DELETE"', $html);
        self::assertStringContainsString('role="dialog"', $html);
        self::assertStringNotContainsString('onsubmit="return confirm', $html);
    }

    public function test_revision_restore_requires_an_active_domain_path_not_only_a_non_trashed_mapping(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        $revision = PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $owner->id,
            'post_title' => 'Restorable title',
            'version' => 0,
            'base_content' => '<p>Restorable body</p>',
            'diff' => null,
            'ip' => '127.0.0.1',
            'md5code' => md5('<p>Restorable body</p>'),
        ]);

        DomainManager::query()->where('domainid', $groupId)->update(['bTrash' => true]);

        $this->actingAs($owner)
            ->post('/post/restore/' . $revision->id)
            ->assertStatus(409);

        self::assertSame('Original title', $post->fresh()->post_title);
        self::assertSame('<p>Original body</p>', $post->fresh()->post_content);
        self::assertSame(0, (int) PostReversion::query()->where('postid', $post->id)->max('version'));
        $this->assertDatabaseCount('post_reversions', 1);
    }

    public function test_web_post_edit_is_rejected_when_its_domain_path_is_trashed(): void
    {
        [$owner, $groupId] = $this->makeGroup();
        $post = $this->makePost($owner, $groupId);
        DomainManager::query()->where('domainid', $groupId)->update(['bTrash' => true]);

        $this->actingAs($owner)
            ->post(route('post.update'), [
                'groupid' => $groupId,
                'postid' => $post->id,
                'title' => 'Must remain unchanged',
                'content' => '<p>Must remain unchanged</p>',
            ])
            ->assertNotFound();

        self::assertSame('Original title', $post->fresh()->post_title);
        self::assertSame('<p>Original body</p>', $post->fresh()->post_content);
        $this->assertDatabaseCount('post_reversions', 0);
    }

    private function makeGroup(array $attributes = []): array
    {
        $owner = User::factory()->create(['role' => 'user']);
        $groupId = 'root.' . fake()->unique()->numberBetween(10000, 999999);

        DomainManager::query()->create(array_merge([
            'userid' => $owner->id,
            'domainid' => $groupId,
            'm_type' => 'c',
            'any_user_rights' => 0,
            'cDate' => now(),
        ], $attributes));

        return [$owner, $groupId];
    }

    private function makePost(User $owner, string $groupId, string $content = '<p>Original body</p>'): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'Original title',
            'post_author' => $owner->id,
            'post_content' => $content,
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5($content),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $groupId,
            'lang' => 30,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return $post;
    }
}
