<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_persists_comment_fields_with_expected_casts_and_user_relation(): void
    {
        $user = User::factory()->create();
        $comment = DomainComment::query()->create([
            'postid' => 123,
            'comment_ip' => '127.0.0.1',
            'comment_date' => '2026-01-02 03:04:05',
            'comment_content' => 'A behavior-tested comment',
            'comment_approved' => '1',
            'comment_parent' => 0,
            'userid' => $user->id,
            'post_version' => '2',
        ]);

        self::assertIsInt($comment->fresh()->postid);
        self::assertIsInt($comment->fresh()->comment_approved);
        self::assertIsInt($comment->fresh()->post_version);
        self::assertSame('A behavior-tested comment', $comment->fresh()->comment_content);
        self::assertSame($user->id, $comment->user->id);
        self::assertSame('2026-01-02 03:04:05', $comment->fresh()->comment_date->format('Y-m-d H:i:s'));
    }

    public function test_it_returns_child_comments_for_a_parent_comment(): void
    {
        $parent = DomainComment::query()->create([
            'postid' => 123,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Parent comment',
            'comment_parent' => 0,
        ]);
        $child = DomainComment::query()->create([
            'postid' => 123,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Child comment',
            'comment_parent' => $parent->id,
        ]);
        DomainComment::query()->create([
            'postid' => 123,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Unrelated root comment',
            'comment_parent' => 0,
        ]);

        self::assertSame([$child->id], $parent->children()->pluck('id')->all());
    }

    public function test_makecoment_loads_the_requested_comment_or_throws_for_missing_id(): void
    {
        $comment = DomainComment::query()->create([
            'postid' => 123,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Findable comment',
            'comment_parent' => 0,
        ]);

        self::assertSame($comment->id, (new DomainComment())->makecoment($comment->id)->id);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new DomainComment())->makecoment(999999999);
    }
}
