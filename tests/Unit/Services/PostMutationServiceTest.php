<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\PostMutationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PostMutationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_lock_service_locks_posts_and_associations_inside_a_transaction(): void
    {
        $owner = User::factory()->create();
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'mutation-lock-domain',
            'm_type' => 'c',
            'bTrash' => false,
            'cDate' => now(),
        ]);
        $post = DomainPost::query()->create([
            'post_title' => 'Shared lock fixture',
            'post_author' => $owner->id,
            'revised_author' => $owner->id,
            'post_content' => '<p>Fixture</p>',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5('Fixture'),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);
        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'mutation-lock-domain',
            'lang' => 30,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        $service = app(PostMutationService::class);
        DB::transaction(function () use ($service, $post): void {
            self::assertSame($post->id, $service->lockPost((int) $post->id)->id);
            self::assertSame(
                $post->id,
                $service->lockAssociation((int) $post->id, 'mutation-lock-domain', false)->postid
            );
            self::assertSame(
                [(int) $post->id],
                $service->lockPosts([(int) $post->id, (int) $post->id])
            );
        });
    }
}
