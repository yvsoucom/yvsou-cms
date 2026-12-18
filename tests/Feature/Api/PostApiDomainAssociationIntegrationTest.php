<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PostApiDomainAssociationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_creation_requires_domain_write_permission_and_creates_association_atomically(): void
    {
        $owner = $this->makeUser('post-owner');
        $domain = $this->makeDomain($owner, 'api-post-domain.example', false, 8);
        $token = $this->token($owner);

        $response = $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'API-created post',
                'post_content' => '<p>Visible in its domain.</p>',
            ])
            ->assertCreated()
            ->assertJsonPath('data.post_title', 'API-created post')
            ->assertJsonPath('data.domain_id', $domain->domainid);

        $postId = (int) $response->json('data.id');

        $this->assertDatabaseHas('domain_posts', [
            'id' => $postId,
            'post_author' => $owner->id,
            'post_status' => 0,
        ]);
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $postId,
            'groupid' => $domain->domainid,
            'guserid' => $owner->id,
            'isTrash' => 0,
        ]);

    }

    public function test_private_domain_write_bit_does_not_allow_an_outsider_to_create_posts(): void
    {
        $owner = $this->makeUser('private-owner');
        $outsider = $this->makeUser('private-outsider');
        $domain = $this->makeDomain($owner, 'private-api-post.example', true, 8);

        $this->withToken($this->token($outsider))
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'Must not be created',
                'post_content' => 'Private domain content.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('domain_posts', 0);
        $this->assertDatabaseCount('domain_post_ids', 0);
    }

    public function test_post_creation_rejects_domains_without_write_permission_and_missing_domain_association(): void
    {
        $owner = $this->makeUser('read-only-owner');
        $domain = $this->makeDomain($owner, 'read-only-api-post.example', false, 0);
        $token = $this->token($owner);

        $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'No write right',
                'post_content' => 'Should be denied.',
            ])
            ->assertForbidden();

        $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'post_title' => 'Missing domain',
                'post_content' => 'Must have association.',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('domain_posts', 0);
    }

    public function test_api_cannot_set_post_moderation_status_and_html_is_sanitized_on_create_and_update(): void
    {
        $owner = $this->makeUser('sanitization-owner');
        $domain = $this->makeDomain($owner, 'sanitize-api-post.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'Safe title',
                'post_content' => '<p>Safe</p><script>alert(1)</script>',
                'post_status' => 2,
                'post_author' => 999999,
            ])
            ->assertCreated()
            ->assertJsonPath('data.post_status', 0);

        $postId = (int) $created->json('data.id');
        $post = DomainPost::query()->findOrFail($postId);
        $this->assertSame($owner->id, (int) $post->post_author);
        $this->assertSame(0, (int) $post->post_status);
        $this->assertStringNotContainsString('<script', $post->post_content);

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$postId, [
                'post_content' => '<p>Updated</p><script>alert(2)</script>',
                'post_status' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.post_status', 0);

        $post->refresh();
        $this->assertSame(0, (int) $post->post_status);
        $this->assertStringNotContainsString('<script', $post->post_content);
        $this->assertSame(md5($post->post_content), $post->md5code);
    }

    public function test_api_post_update_rejects_posts_already_moved_to_trash(): void
    {
        $owner = $this->makeUser('trashed-api-owner');
        $domain = $this->makeDomain($owner, 'trashed-api-post.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'Post before trash',
                'post_content' => '<p>Original content</p>',
            ])
            ->assertCreated();

        $postId = (int) $created->json('data.id');

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'?groupid='.$domain->domainid)
            ->assertOk()
            ->assertJsonPath('data.isTrash', true);

        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $postId,
            'groupid' => $domain->domainid,
            'isTrash' => 1,
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$postId, [
                'post_title' => 'Must not overwrite trashed post',
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('domain_posts', [
            'id' => $postId,
            'post_title' => 'Post before trash',
            'post_status' => 0,
        ]);
    }

    public function test_api_post_update_rejects_a_stale_editor_timestamp_after_a_concurrent_change(): void
    {
        $owner = $this->makeUser('stale-api-owner');
        $domain = $this->makeDomain($owner, 'stale-api-post.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)
            ->postJson('/api/v1/posts', [
                'groupid' => $domain->domainid,
                'post_title' => 'Initial API post',
                'post_content' => '<p>Initial content</p>',
            ])
            ->assertCreated();

        $postId = (int) $created->json('data.id');
        $openedAt = $created->json('data.updated_at');
        self::assertIsString($openedAt);

        $post = DomainPost::query()->findOrFail($postId);
        $post->update([
            'post_title' => 'Changed by another editor',
            'updated_at' => now()->addMinute(),
        ]);

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$postId, [
                'expected_updated_at' => $openedAt,
                'post_title' => 'Stale API title',
            ])
            ->assertStatus(409);

        self::assertSame('Changed by another editor', $post->fresh()->post_title);
    }

    public function test_api_restore_changes_only_the_selected_association_and_preserves_post_status(): void
    {
        $owner = $this->makeUser('association-restore-owner');
        $domain = $this->makeDomain($owner, 'association-restore.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'groupid' => $domain->domainid,
            'post_title' => 'Restore test',
            'post_content' => 'Content',
        ])->assertCreated();
        $postId = (int) $created->json('data.id');

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'?groupid='.$domain->domainid)
            ->assertOk();

        $this->withToken($token)
            ->patchJson('/api/v1/posts/'.$postId.'/restore', [
                'groupid' => $domain->domainid,
            ])
            ->assertOk()
            ->assertJsonPath('data.isTrash', false);

        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $postId,
            'groupid' => $domain->domainid,
            'isTrash' => 0,
        ]);
        $this->assertDatabaseHas('domain_posts', [
            'id' => $postId,
            'post_status' => 0,
        ]);
    }

    public function test_permanent_deletion_removes_only_the_selected_trashed_association_when_another_domain_remains(): void
    {
        $owner = $this->makeUser('association-delete-owner');
        $first = $this->makeDomain($owner, 'association-delete-a.example', false, 8);
        $second = $this->makeDomain($owner, 'association-delete-b.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'groupid' => $first->domainid,
            'post_title' => 'Shared post',
            'post_content' => 'Shared content',
        ])->assertCreated();
        $postId = (int) $created->json('data.id');

        DomainPostId::query()->create([
            'postid' => $postId,
            'groupid' => $second->domainid,
            'guserid' => $owner->id,
            'lang' => 1,
        ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'?groupid='.$second->domainid)
            ->assertOk();

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'/associations/'.$second->domainid)
            ->assertOk()
            ->assertJsonPath('data.post_deleted', false);

        $this->assertDatabaseHas('domain_posts', ['id' => $postId]);
        $this->assertDatabaseHas('domain_post_ids', [
            'postid' => $postId,
            'groupid' => $first->domainid,
            'isTrash' => 0,
        ]);
        $this->assertDatabaseMissing('domain_post_ids', [
            'postid' => $postId,
            'groupid' => $second->domainid,
        ]);
    }

    public function test_post_is_deleted_only_when_its_last_association_is_permanently_removed(): void
    {
        $owner = $this->makeUser('last-association-owner');
        $first = $this->makeDomain($owner, 'last-association-a.example', false, 8);
        $second = $this->makeDomain($owner, 'last-association-b.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'groupid' => $first->domainid,
            'post_title' => 'Post with two associations',
            'post_content' => 'Content',
        ])->assertCreated();
        $postId = (int) $created->json('data.id');

        DomainPostId::query()->create([
            'postid' => $postId,
            'groupid' => $second->domainid,
            'guserid' => $owner->id,
            'lang' => 1,
        ]);

        foreach ([$first->domainid, $second->domainid] as $groupId) {
            $this->withToken($token)
                ->deleteJson('/api/v1/posts/'.$postId.'?groupid='.$groupId)
                ->assertOk();
        }

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'/associations/'.$first->domainid)
            ->assertOk()
            ->assertJsonPath('data.post_deleted', false);
        $this->assertDatabaseHas('domain_posts', ['id' => $postId]);

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'/associations/'.$second->domainid)
            ->assertOk()
            ->assertJsonPath('data.post_deleted', true);
        $this->assertDatabaseMissing('domain_posts', ['id' => $postId]);
        $this->assertDatabaseMissing('domain_post_ids', ['postid' => $postId]);
    }

    public function test_booking_history_blocks_deletion_of_the_last_post_association(): void
    {
        $owner = $this->makeUser('booking-retention-owner');
        $requester = $this->makeUser('booking-retention-requester');
        $domain = $this->makeDomain($owner, 'booking-retention.example', false, 8);
        $token = $this->token($owner);

        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'groupid' => $domain->domainid,
            'post_title' => 'Post with booking history',
            'post_content' => 'Content',
        ])->assertCreated();
        $postId = (int) $created->json('data.id');

        Booking::query()->create([
            'post_id' => $postId,
            'requester_id' => $requester->id,
            'status' => 'cancelled',
        ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'?groupid='.$domain->domainid)
            ->assertOk();

        $this->withToken($token)
            ->deleteJson('/api/v1/posts/'.$postId.'/associations/'.$domain->domainid)
            ->assertStatus(409);

        $this->assertDatabaseHas('domain_posts', ['id' => $postId]);
        $this->assertDatabaseHas('bookings', [
            'post_id' => $postId,
            'requester_id' => $requester->id,
            'status' => 'cancelled',
        ]);
    }

    private function makeDomain(User $owner, string $domainId, bool $private, int $anyRights): DomainManager
    {
        return DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => $domainId,
            'm_type' => 'c',
            'bHide' => $private,
            'bTrash' => false,
            'owner_rights' => 0,
            'own_group_rights' => 0,
            'grant_group_rights' => 0,
            'grant_user_rights' => 0,
            'any_user_rights' => $anyRights,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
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
            ['posts.write', 'posts.read'],
            'post-domain-association-test'
        );
    }
}
