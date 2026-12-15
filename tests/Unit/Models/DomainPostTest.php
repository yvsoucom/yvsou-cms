<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_casts_post_metadata_and_resolves_its_modifier(): void
    {
        $author = User::factory()->create();
        $post = DomainPost::query()->create([
            'post_title' => 'Domain post behavior',
            'post_author' => (string) $author->id,
            'revised_author' => (string) $author->id,
            'post_content' => 'Body',
            'post_date' => '2026-01-02 03:04:05',
            'updated_at' => '2026-01-03 04:05:06',
            'post_status' => '0',
            'ip' => '127.0.0.1',
            'md5code' => md5('domain-post'),
            'rights' => '44444',
            'comment_rights' => '66666',
            'canzip' => 1,
        ]);

        $fresh = $post->fresh();

        self::assertIsInt($fresh->post_author);
        self::assertIsInt($fresh->post_status);
        self::assertInstanceOf(\Illuminate\Support\Carbon::class, $fresh->post_date);
        self::assertTrue($fresh->canzip);
        self::assertSame($author->id, $fresh->modifiedBy->id);
    }

    public function test_postgroups_uses_the_legacy_postid_foreign_key(): void
    {
        $author = User::factory()->create();
        $post = DomainPost::query()->create([
            'post_title' => 'Post groups relation',
            'post_author' => $author->id,
            'revised_author' => $author->id,
            'post_content' => 'Body',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('post-groups'),
        ]);

        $matching = DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'root.1',
            'lang' => 30,
            'guserid' => $author->id,
            'gDate' => now(),
        ]);
        DomainPostId::query()->create([
            'postid' => $post->id + 1,
            'groupid' => 'root.2',
            'lang' => 30,
            'guserid' => $author->id,
            'gDate' => now(),
        ]);

        self::assertSame([$matching->id], $post->postgroups()->pluck('id')->all());
    }
}
