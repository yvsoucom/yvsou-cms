<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\CommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_comments_for_one_post_only(): void
    {
        DB::table('domain_comments')->insert([
            ['postid' => 1001, 'comment_content' => 'first', 'userid' => null],
            ['postid' => 1001, 'comment_content' => 'second', 'userid' => null],
            ['postid' => 1002, 'comment_content' => 'another post', 'userid' => null],
        ]);

        self::assertSame(2, (new CommentService())->getCommentNumbers(1001));
        self::assertSame(1, (new CommentService())->getCommentNumbers(1002));
        self::assertSame(0, (new CommentService())->getCommentNumbers(9999));
    }

    public function test_comment_author_check_requires_the_authenticated_comment_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $commentId = DB::table('domain_comments')->insertGetId([
            'postid' => 2001,
            'comment_content' => 'owned comment',
            'userid' => $owner->id,
        ]);

        self::assertFalse((new CommentService())->isCommentAuthor($commentId));

        Auth::login($otherUser);
        self::assertFalse((new CommentService())->isCommentAuthor($commentId));

        Auth::login($owner);
        self::assertTrue((new CommentService())->isCommentAuthor($commentId));
    }

    public function test_it_counts_replies_to_a_parent_comment_within_the_same_post(): void
    {
        DB::table('domain_comments')->insert([
            ['postid' => 3001, 'comment_parent' => 50, 'comment_content' => 'reply one', 'userid' => null],
            ['postid' => 3001, 'comment_parent' => 50, 'comment_content' => 'reply two', 'userid' => null],
            ['postid' => 3002, 'comment_parent' => 50, 'comment_content' => 'other post', 'userid' => null],
        ]);

        self::assertSame(2, (new CommentService())->isParentComment(3001, 50));
        self::assertSame(0, (new CommentService())->isParentComment(3001, 999));
    }

    public function test_it_returns_only_the_requested_parent_comments_and_selected_fields(): void
    {
        DB::table('domain_comments')->insert([
            [
                'postid' => 4001,
                'comment_parent' => 70,
                'comment_content' => 'expected reply',
                'comment_approved' => 1,
                'userid' => 12,
            ],
            [
                'postid' => 4001,
                'comment_parent' => 71,
                'comment_content' => 'different parent',
                'comment_approved' => 1,
                'userid' => 13,
            ],
            [
                'postid' => 4002,
                'comment_parent' => 70,
                'comment_content' => 'different post',
                'comment_approved' => 1,
                'userid' => 14,
            ],
        ]);

        $comments = (new CommentService())->getChildrenComments(4001, 70);

        self::assertCount(1, $comments);
        self::assertSame('expected reply', $comments->first()->comment_content);
        self::assertSame(12, (int) $comments->first()->userid);
        self::assertArrayNotHasKey('comment_ip', $comments->first()->getAttributes());
    }
}
