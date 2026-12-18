<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainManager;
use App\Models\User;
use App\Services\DomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainPermanentDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_permanent_delete_removes_trashed_subtree_and_its_relationships_but_preserves_shared_posts(): void
    {
        $owner = User::factory()->create();
        $this->createDomain('901', $owner, true);
        $this->createDomain('901.902', $owner, true);
        $this->createDomain('901.902.903', $owner, true);
        $this->createDictionary(901, $owner->id);
        $this->createDictionary(902, $owner->id);
        $this->createDictionary(903, $owner->id);

        DB::table('domain_tree_child_ids')->insert([
            ['domainid' => '901', 'child_id' => 902],
            ['domainid' => '901.902', 'child_id' => 903],
        ]);
        DB::table('domain_names')->insert([
            'userid' => $owner->id,
            'checked' => 0,
            'domainid' => '901.902',
            'rights' => false,
            'name4group' => 'Member',
        ]);
        DB::table('domain_grant_users')->insert([
            'domainid' => '901.902.903',
            'userid' => $owner->id,
        ]);
        DB::table('domain_grant_groups')->insert([
            'domainid' => 'another-domain',
            'grant_domain' => '901.902',
        ]);

        DB::table('domain_posts')->insert([
            [
                'id' => 1001,
                'post_title' => 'Exclusive post',
                'post_author' => $owner->id,
                'post_content' => 'exclusive',
                'post_date' => now(),
                'ip' => '127.0.0.1',
                'md5code' => md5('exclusive'),
            ],
            [
                'id' => 1002,
                'post_title' => 'Shared post',
                'post_author' => $owner->id,
                'post_content' => 'shared',
                'post_date' => now(),
                'ip' => '127.0.0.1',
                'md5code' => md5('shared'),
            ],
        ]);
        DB::table('domain_post_ids')->insert([
            ['postid' => 1001, 'groupid' => '901.902', 'lang' => 1, 'guserid' => $owner->id, 'gDate' => now(), 'isTrash' => false],
            ['postid' => 1002, 'groupid' => '901.902.903', 'lang' => 1, 'guserid' => $owner->id, 'gDate' => now(), 'isTrash' => false],
            ['postid' => 1002, 'groupid' => 'unrelated-domain', 'lang' => 1, 'guserid' => $owner->id, 'gDate' => now(), 'isTrash' => false],
        ]);
        DB::table('domain_comments')->insert([
            ['postid' => 1001, 'comment_content' => 'exclusive comment'],
            ['postid' => 1002, 'comment_content' => 'shared comment'],
        ]);

        self::assertTrue(app(DomainService::class)->permanentlyDeleteDomain('901'));

        $this->assertDatabaseMissing('domain_managers', ['domainid' => '901']);
        $this->assertDatabaseMissing('domain_managers', ['domainid' => '901.902']);
        $this->assertDatabaseMissing('domain_managers', ['domainid' => '901.902.903']);
        $this->assertDatabaseMissing('domain_names', ['domainid' => '901.902']);
        $this->assertDatabaseMissing('domain_grant_users', ['domainid' => '901.902.903']);
        $this->assertDatabaseMissing('domain_grant_groups', ['grant_domain' => '901.902']);
        $this->assertDatabaseMissing('domain_tree_child_ids', ['domainid' => '901']);
        $this->assertDatabaseMissing('domain_trees', ['id' => 901]);
        $this->assertDatabaseMissing('domain_title_registry', ['domain_id' => 901]);
        $this->assertDatabaseMissing('domain_dicts', ['id' => 902]);
        $this->assertDatabaseMissing('domain_id_manages', ['dictid' => 903]);
        $this->assertDatabaseMissing('domain_post_ids', ['groupid' => '901.902']);
        $this->assertDatabaseMissing('domain_posts', ['id' => 1001]);
        $this->assertDatabaseMissing('domain_comments', ['postid' => 1001]);

        $this->assertDatabaseHas('domain_posts', ['id' => 1002]);
        $this->assertDatabaseHas('domain_post_ids', ['postid' => 1002, 'groupid' => 'unrelated-domain']);
        $this->assertDatabaseHas('domain_comments', ['postid' => 1002]);
    }

    public function test_permanent_delete_rejects_an_active_descendant_without_deleting_anything(): void
    {
        $owner = User::factory()->create();
        $this->createDomain('911', $owner, true);
        $this->createDomain('911.912', $owner, false);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '911',
            'child_id' => 912,
        ]);

        self::assertFalse(app(DomainService::class)->permanentlyDeleteDomain('911'));

        $this->assertDatabaseHas('domain_managers', ['domainid' => '911', 'bTrash' => true]);
        $this->assertDatabaseHas('domain_managers', ['domainid' => '911.912', 'bTrash' => false]);
        $this->assertDatabaseHas('domain_tree_child_ids', ['domainid' => '911', 'child_id' => 912]);
    }


    public function test_permanent_delete_rejects_a_missing_descendant_record_without_partial_deletion(): void
    {
        $owner = User::factory()->create();
        $this->createDomain('921', $owner, true);
        $this->createDictionary(921, $owner->id);

        DB::table('domain_tree_child_ids')->insert([
            'domainid' => '921',
            'child_id' => 922,
        ]);

        self::assertFalse(app(DomainService::class)->permanentlyDeleteDomain('921'));

        $this->assertDatabaseHas('domain_managers', [
            'domainid' => '921',
            'bTrash' => true,
        ]);
        $this->assertDatabaseHas('domain_tree_child_ids', [
            'domainid' => '921',
            'child_id' => 922,
        ]);
        $this->assertDatabaseHas('domain_dicts', ['id' => 921]);
        $this->assertDatabaseHas('domain_id_manages', [
            'dictid' => 921,
            'userid' => $owner->id,
        ]);
    }

    public function test_permanent_delete_rejects_orphaning_a_post_with_booking_history_without_partial_deletion(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $this->createDomain('931', $owner, true);
        $this->createDictionary(931, $owner->id);

        DB::table('domain_posts')->insert([
            'id' => 1031,
            'post_title' => 'Post with booking history',
            'post_author' => $owner->id,
            'post_content' => 'Content',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Content'),
        ]);
        DB::table('domain_post_ids')->insert([
            'postid' => 1031,
            'groupid' => '931',
            'lang' => 1,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => true,
        ]);
        DB::table('bookings')->insert([
            'post_id' => 1031,
            'requester_id' => $requester->id,
            'status' => 'cancelled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse(app(DomainService::class)->permanentlyDeleteDomain('931'));

        $this->assertDatabaseHas('domain_managers', ['domainid' => '931', 'bTrash' => true]);
        $this->assertDatabaseHas('domain_post_ids', ['postid' => 1031, 'groupid' => '931']);
        $this->assertDatabaseHas('domain_posts', ['id' => 1031]);
        $this->assertDatabaseHas('bookings', [
            'post_id' => 1031,
            'requester_id' => $requester->id,
            'status' => 'cancelled',
        ]);
    }

    private function createDomain(string $domainId, User $owner, bool $trashed): void
    {
        DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => $trashed,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    private function createDictionary(int $id, int $userId): void
    {
        $title = 'Domain ' . $id;
        DB::table('domain_dicts')->insert([
            'id' => $id,
            'title' => $title,
            'lang' => 1,
            'description' => null,
        ]);
        DB::table('domain_title_registry')->insert([
            'domain_id' => $id,
            'lang' => 1,
            'title' => $title,
            'normalized_title' => mb_strtolower($title, 'UTF-8'),
        ]);
        DB::table('domain_id_manages')->insert([
            'dictid' => $id,
            'm_type' => 'c',
            'userid' => $userId,
        ]);
    }
}
