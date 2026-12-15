<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainPost;
use App\Models\PostReversion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PostReversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_revision_casts_diff_and_resolves_post_and_user_relationships(): void
    {
        $user = User::factory()->create();
        $post = DomainPost::query()->create([
            'post_title' => 'Versioned article',
            'post_author' => $user->id,
            'revised_author' => $user->id,
            'post_content' => '<p>Initial</p>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('initial'),
        ]);

        $revision = PostReversion::query()->create([
            'postid' => $post->id,
            'userid' => $user->id,
            'post_title' => 'Versioned article v2',
            'version' => '2',
            'base_content' => null,
            'diff' => [
                ['type' => 'inserted', 'line' => 'Added paragraph'],
            ],
            'ip' => '127.0.0.1',
            'updated_at' => now(),
            'md5code' => md5('revision'),
        ]);

        $fresh = $revision->fresh();

        self::assertIsInt($fresh->postid);
        self::assertIsInt($fresh->userid);
        self::assertIsInt($fresh->version);
        self::assertSame(2, $fresh->version);
        self::assertSame('Versioned article', $fresh->post->post_title);
        self::assertSame($user->id, $fresh->user->id);
        self::assertSame($user->id, $fresh->modifiedBy->id);
        self::assertSame('inserted', $fresh->diff[0]['type']);
    }
}
