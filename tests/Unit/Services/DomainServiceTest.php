<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Booking;
use App\Models\DomainComment;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\DomainLifecycleService;
use App\Services\DomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DomainServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_title_for_the_requested_language(): void
    {
        DB::table('domain_trees')->insert([
            'id' => 81001,
            'domain_dict_name' => 'English domain title',
            'lang' => 30,
            'description' => 'English description',
        ]);

        $service = new DomainService();

        self::assertSame('English domain title', $service->get_title_by_id(81001, 30));
        self::assertSame('English description', $service->get_titledescription_by_id(81001, 30));
    }

    public function test_it_returns_null_when_no_localized_domain_entry_exists(): void
    {
        $service = new DomainService();

        self::assertNull($service->get_title_by_id(999999, 30));
        self::assertNull($service->get_titledescription_by_id(999999, 30));
    }

    public function test_child_creation_requires_every_ancestor_to_remain_active_under_lock(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => true, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        $method = new \ReflectionMethod(DomainService::class, 'lockActiveParentPathForChildCreation');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $method->invoke(new DomainService(), 'root.1');
    }

    public function test_child_creation_accepts_an_active_locked_parent_path(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        $method = new \ReflectionMethod(DomainService::class, 'lockActiveParentPathForChildCreation');
        $method->invoke(new DomainService(), 'root.1');

        self::assertTrue(true);
    }

    public function test_shared_domain_lifecycle_service_serializes_trash_restore_and_permanent_delete(): void
    {
        $owner = User::factory()->create();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'lifecycle-'.uniqid(),
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        $domainId = (string) DomainManager::query()->where('userid', $owner->id)->value('domainid');
        $lifecycle = app(DomainLifecycleService::class);

        self::assertSame('trashed', $lifecycle->trash($owner, $domainId));
        self::assertSame('already_trashed', $lifecycle->trash($owner, $domainId));
        self::assertSame('restored', $lifecycle->restore($owner, $domainId));
        self::assertSame('not_trashed', $lifecycle->permanentlyDelete($owner, $domainId));
        self::assertSame('trashed', $lifecycle->trash($owner, $domainId));
        self::assertSame('deleted', $lifecycle->permanentlyDelete($owner, $domainId));

        $this->assertDatabaseMissing('domain_managers', ['domainid' => $domainId]);
    }

    public function test_descendant_trash_and_restore_remain_independent_when_parent_is_trashed(): void
    {
        $owner = User::factory()->create();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '600',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '600.601',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '600',
            'child_id' => 601,
        ]);

        $lifecycle = app(DomainLifecycleService::class);
        self::assertSame('trashed', $lifecycle->trash($owner, '600.601'));
        self::assertSame('restored', $lifecycle->restore($owner, '600.601'));

        $this->assertDatabaseHas('domain_managers', ['domainid' => '600', 'bTrash' => true]);
        $this->assertDatabaseHas('domain_managers', ['domainid' => '600.601', 'bTrash' => false]);
        self::assertFalse(app(DomainService::class)->isActiveDomainPath('600.601'));
    }

    public function test_permanent_subtree_deletion_preserves_a_post_and_comments_when_another_domain_still_references_it(): void
    {
        $owner = User::factory()->create();
        $this->createTrashedDomainSubtree();
        $post = $this->createMappedPost($owner, '500.501');
        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'outside-domain',
            'lang' => 30,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);
        $comment = $this->createComment($owner, $post);

        self::assertTrue((new DomainService())->permanentlyDeleteDomain('500'));

        $this->assertDatabaseMissing('domain_managers', ['domainid' => '500']);
        $this->assertDatabaseMissing('domain_managers', ['domainid' => '500.501']);
        $this->assertDatabaseMissing('domain_post_ids', ['postid' => $post->id, 'groupid' => '500.501']);
        $this->assertDatabaseHas('domain_post_ids', ['postid' => $post->id, 'groupid' => 'outside-domain']);
        $this->assertDatabaseHas('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseHas('domain_comments', ['id' => $comment->id]);
    }

    public function test_permanent_subtree_deletion_removes_orphaned_post_and_its_comments(): void
    {
        $owner = User::factory()->create();
        $this->createTrashedDomainSubtree();
        $post = $this->createMappedPost($owner, '500.501');
        $comment = $this->createComment($owner, $post);

        self::assertTrue((new DomainService())->permanentlyDeleteDomain('500'));

        $this->assertDatabaseMissing('domain_post_ids', ['postid' => $post->id]);
        $this->assertDatabaseMissing('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('domain_comments', ['id' => $comment->id]);
    }

    public function test_permanent_subtree_deletion_preserves_booking_history_and_private_files(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $this->createTrashedDomainSubtree();
        $post = $this->createMappedPost($owner, '500.501');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $owner->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/private-document.pdf',
        ]);
        $path = 'bookings/'.$booking->id.'/private-document.pdf';
        $booking->update(['tmp_file' => $path]);
        Storage::disk('local')->put($path, 'private booking document');

        // Booking rows are durable request history. Deleting the final post
        // association must be refused rather than cascading away that history.
        self::assertFalse((new DomainService())->permanentlyDeleteDomain('500'));

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'post_id' => $post->id]);
        $this->assertDatabaseHas('domain_posts', ['id' => $post->id]);
        $this->assertDatabaseHas('domain_post_ids', ['postid' => $post->id, 'groupid' => '500.501']);
        Storage::disk('local')->assertExists($path);
    }

    public function test_permanent_subtree_deletion_refuses_a_live_descendant(): void
    {
        $this->createTrashedDomainSubtree();
        DomainManager::query()->where('domainid', '500.501')->update(['bTrash' => false]);

        self::assertFalse((new DomainService())->permanentlyDeleteDomain('500'));
        $this->assertDatabaseHas('domain_managers', ['domainid' => '500']);
        $this->assertDatabaseHas('domain_managers', ['domainid' => '500.501']);
    }

    private function createTrashedDomainSubtree(): void
    {
        $owner = User::factory()->create();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '500',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => '500.501',
            'm_type' => 'c',
            'bTrash' => true,
            'cDate' => now(),
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '500',
            'child_id' => 501,
        ]);
    }

    private function createMappedPost(User $owner, string $groupId): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'Subtree cleanup post',
            'post_author' => $owner->id,
            'revised_author' => $owner->id,
            'post_content' => '<p>Content</p>',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5('Content'),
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

    private function createComment(User $author, DomainPost $post): DomainComment
    {
        return DomainComment::query()->create([
            'postid' => $post->id,
            'comment_ip' => '127.0.0.1',
            'comment_date' => now(),
            'comment_content' => 'Comment retained only with its post',
            'comment_parent' => 0,
            'userid' => $author->id,
            'post_version' => 0,
            'comment_approved' => DomainComment::STATUS_APPROVED,
        ]);
    }

    public function test_it_returns_child_ids_for_the_normalized_domain_id(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1.1001', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1.1002', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.2', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.2.2001', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        DB::table('domain_tree_child_ids')->insert([
            ['domainid' => 'root.1', 'child_id' => 1001],
            ['domainid' => 'root.1', 'child_id' => 1002],
            ['domainid' => 'root.2', 'child_id' => 2001],
        ]);

        self::assertSame(
            ['1001', '1002'],
            (new DomainService())->get_children_by_groupid(' root.1 ')
        );
    }
}
