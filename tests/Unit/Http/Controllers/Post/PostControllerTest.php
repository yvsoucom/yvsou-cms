<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Post;

use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\DomainManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class PostControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_comment_submission_requires_content_and_a_valid_post(): void
    {
        $user = User::factory()->create();
        $post = $this->makePost($user, '00002');

        $this->actingAs($user)
            ->post(route('post.commentstore'), [
                'groupid' => 'root.1',
                'comment_postid' => $post->id,
                'comment_content' => '',
            ])
            ->assertSessionHasErrors('comment_content');

        $this->assertDatabaseCount('domain_comments', 0);
    }

    public function test_comment_submission_is_denied_when_comment_write_permission_is_absent(): void
    {
        $user = User::factory()->create();
        $post = $this->makePost($user, '00000');

        $this->actingAs($user)
            ->post(route('post.commentstore'), [
                'groupid' => 'root.1',
                'comment_postid' => $post->id,
                'comment_content' => 'Unauthorized comment',
            ])
            ->assertRedirect('/')
            ->assertSessionHas('message', 'No right to create new post in this domain.');

        $this->assertDatabaseCount('domain_comments', 0);
    }

    public function test_authorized_comment_is_saved_and_notifications_use_the_post_url(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $commenter = User::factory()->create();
        $post = $this->makePost($owner, '00002');
        $url = route('post.index', ['groupid' => 'root.1', 'pid' => $post->id]);

        $this->actingAs($commenter)
            ->post(route('post.commentstore'), [
                'groupid' => 'root.1',
                'comment_postid' => $post->id,
                'comment_content' => 'A permitted comment',
            ])
            ->assertRedirect($url);

        $this->assertDatabaseHas('domain_comments', [
            'postid' => $post->id,
            'userid' => $commenter->id,
            'comment_content' => 'A permitted comment',
            'comment_parent' => 0,
            'comment_approved' => 0,
        ]);

        Notification::assertSentTo(
            $commenter,
            \App\Notifications\CommentPublished::class,
            fn ($notification) => $notification->location === $url
        );
        Notification::assertSentTo(
            $owner,
            \App\Notifications\PostCommented::class,
            fn ($notification) => $notification->location === $url
        );
    }

    private function makePost(User $author, string $commentRights): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'Comment permission test',
            'post_author' => $author->id,
            'revised_author' => $author->id,
            'post_content' => 'Post content',
            'post_date' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5($commentRights),
            'rights' => '44444',
            'comment_rights' => $commentRights,
        ]);

        DomainManager::query()->firstOrCreate(
            ['domainid' => 'root.1', 'm_type' => 'c'],
            [
                'userid' => $author->id,
                'any_user_rights' => 4,
                'bHide' => false,
                'bTrash' => false,
                'IP' => '127.0.0.1',
                'cDate' => now(),
            ],
        );

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'root.1',
            'lang' => 1,
            'guserid' => $author->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return $post;
    }
}
