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
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class CommentApiMassAssignmentSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('domain_posts')->insert([
            'id' => 1,
            'post_title' => 'Comment security post',
            'post_author' => 1,
            'post_content' => 'Post content',
            'post_date' => now(),
            'post_status' => 0,
            'rights' => '44444',
            'comment_rights' => '66666',
            'ip' => '127.0.0.1',
            'md5code' => md5('post-content'),
        ]);

        DomainManager::query()->create([
            'userid' => 99999,
            'domainid' => 'comment-security.example',
            'm_type' => 'c',
            'any_user_rights' => 12,
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => 1,
            'groupid' => 'comment-security.example',
            'lang' => 1,
            'guserid' => 1,
            'gDate' => now(),
            'isTrash' => false,
        ]);
    }

    public function test_comment_creation_sanitizes_html_and_uses_server_controlled_identity_and_moderation(): void
    {
        $actor = $this->makeUser('comment-actor');
        $attacker = $this->makeUser('comment-attacker');

        $response = $this->withToken($this->token($actor))
            ->postJson('/api/v1/comments', [
                'postid' => 1,
                'comment_content' => '<p>Safe</p><script>alert(1)</script>',
                'userid' => $attacker->id,
                'comment_approved' => 1,
            ])
            ->assertCreated();

        $commentId = (int) $response->json('data.id');
        $comment = DomainComment::query()->findOrFail($commentId);

        $this->assertSame($actor->id, (int) $comment->userid);
        $this->assertSame(0, (int) $comment->comment_approved);
        $this->assertStringNotContainsString('<script', $comment->comment_content);
        $this->assertStringContainsString('<p>Safe</p>', $comment->comment_content);
    }

    public function test_comment_update_sanitizes_html_and_ignores_post_version_mass_assignment(): void
    {
        $actor = $this->makeUser('comment-owner');
        $comment = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $actor->id,
            'comment_content' => 'Original',
            'comment_date' => now(),
            'comment_approved' => 0,
            'comment_parent' => 0,
            'post_version' => 7,
            'comment_ip' => '127.0.0.1',
        ]);

        $this->withToken($this->token($actor))
            ->patchJson('/api/v1/comments/'.$comment->id, [
                'comment_content' => '<p>Updated</p><script>alert(2)</script>',
                'post_version' => 99,
                'userid' => 999999,
                'comment_approved' => 1,
            ])
            ->assertOk();

        $comment->refresh();
        $this->assertSame(7, (int) $comment->post_version);
        $this->assertSame($actor->id, (int) $comment->userid);
        $this->assertSame(0, (int) $comment->comment_approved);
        $this->assertStringNotContainsString('<script', $comment->comment_content);
        $this->assertStringContainsString('<p>Updated</p>', $comment->comment_content);
    }

    public function test_comment_cannot_be_assigned_as_its_own_parent(): void
    {
        $actor = $this->makeUser('comment-cycle-owner');
        $comment = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $actor->id,
            'comment_content' => 'No cycle',
            'comment_date' => now(),
            'comment_approved' => 0,
            'comment_parent' => 0,
            'post_version' => 1,
            'comment_ip' => '127.0.0.1',
        ]);

        $this->withToken($this->token($actor))
            ->patchJson('/api/v1/comments/'.$comment->id, [
                'comment_parent' => $comment->id,
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('domain_comments', [
            'id' => $comment->id,
            'comment_parent' => 0,
        ]);
    }

    public function test_public_comment_api_exposes_only_approved_comments(): void
    {
        $author = $this->makeUser('comment-visibility-author');
        $pending = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $author->id,
            'comment_content' => 'Pending must stay private',
            'comment_date' => now(),
            'comment_approved' => DomainComment::STATUS_PENDING,
            'comment_parent' => 0,
            'comment_ip' => '127.0.0.1',
        ]);
        $approved = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $author->id,
            'comment_content' => 'Approved comment is public',
            'comment_date' => now(),
            'comment_approved' => DomainComment::STATUS_APPROVED,
            'comment_parent' => 0,
            'comment_ip' => '127.0.0.1',
        ]);

        $this->getJson('/api/v1/comments')
            ->assertOk()
            ->assertJsonFragment(['id' => $approved->id])
            ->assertJsonMissing(['id' => $pending->id]);

        $this->getJson('/api/v1/comments/'.$pending->id)
            ->assertNotFound();

        $this->getJson('/api/v1/comments/'.$approved->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $approved->id]);
    }


    public function test_public_comment_collection_excludes_comments_on_private_posts(): void
    {
        DB::table('domain_posts')->insert([
            'id' => 2,
            'post_title' => 'Private comment parent',
            'post_author' => 1,
            'post_content' => 'Private post content',
            'post_date' => now(),
            'post_status' => 0,
            'rights' => '44444',
            'comment_rights' => '66666',
            'ip' => '127.0.0.1',
            'md5code' => md5('private-post-content'),
        ]);

        DomainManager::query()->create([
            'userid' => 99999,
            'domainid' => 'comment-private.example',
            'm_type' => 'c',
            'any_user_rights' => 0,
            'bHide' => true,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => 2,
            'groupid' => 'comment-private.example',
            'lang' => 1,
            'guserid' => 1,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        $author = $this->makeUser('comment-collection-visibility');
        $publicComment = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $author->id,
            'comment_content' => 'Visible public comment',
            'comment_date' => now(),
            'comment_approved' => DomainComment::STATUS_APPROVED,
            'comment_parent' => 0,
            'comment_ip' => '127.0.0.1',
        ]);
        $privateComment = DomainComment::query()->create([
            'postid' => 2,
            'userid' => $author->id,
            'comment_content' => 'Must not expose private activity',
            'comment_date' => now()->addSecond(),
            'comment_approved' => DomainComment::STATUS_APPROVED,
            'comment_parent' => 0,
            'comment_ip' => '127.0.0.1',
        ]);

        $this->getJson('/api/v1/comments')
            ->assertOk()
            ->assertJsonFragment(['id' => $publicComment->id])
            ->assertJsonMissing(['id' => $privateComment->id]);
    }

    public function test_comment_moderation_queue_returns_only_pending_comments_on_posts_the_actor_owns(): void
    {
        $owner = $this->makeUser('comment-moderation-owner');
        $outsider = $this->makeUser('comment-moderation-outsider');
        DB::table('domain_posts')->where('id', 1)->update(['post_author' => $owner->id]);

        $pending = DomainComment::query()->create([
            'postid' => 1,
            'userid' => $outsider->id,
            'comment_content' => 'Pending comment for the owner',
            'comment_date' => now(),
            'comment_approved' => DomainComment::STATUS_PENDING,
            'comment_parent' => 0,
            'comment_ip' => '127.0.0.1',
        ]);

        $this->withToken($this->token($owner))
            ->getJson('/api/v1/comments/moderation')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $pending->id,
                'post_title' => 'Comment security post',
                'comment_approved' => DomainComment::STATUS_PENDING,
            ]);

        $this->withToken($this->token($outsider))
            ->getJson('/api/v1/comments/moderation')
            ->assertOk()
            ->assertJsonMissing(['id' => $pending->id]);
    }

    private function makeUser(string $prefix): User
    {
        return User::query()->create([
            'name' => $prefix.'-'.uniqid(),
            'alias_name' => $prefix.'-alias-'.uniqid(),
            'email' => $prefix.'-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['comments.write'],
            'comment-mass-assignment-test'
        );
    }
}
