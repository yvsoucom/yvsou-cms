<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\DomainPost;
use App\Services\PostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PostServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reads_post_metadata_from_the_persisted_record(): void
    {
        $postId = DB::table('domain_posts')->insertGetId([
            'post_title' => 'Service behavior test',
            'post_author' => 42,
            'revised_author' => null,
            'post_content' => 'Test content',
            'post_date' => '2026-01-02 03:04:05',
            'ip' => '127.0.0.1',
            'md5code' => md5('service behavior test'),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

        $service = new PostService();

        self::assertSame('Service behavior test', $service->getPostTitle($postId));
        self::assertSame(42, (int) $service->getPostAuthor($postId));
        self::assertSame(
            '2026-01-02 03:04:05',
            $service->getPostDate($postId)->format('Y-m-d H:i:s')
        );
        self::assertSame('44444', $service->getPostRights($postId));
        self::assertSame('66666', $service->getComment_rights($postId));
        self::assertInstanceOf(DomainPost::class, $service->getPostFromPostid($postId));
    }

    public function test_missing_post_ids_return_null_metadata_and_no_model(): void
    {
        $service = new PostService();

        self::assertNull($service->getPostTitle(999999999));
        self::assertNull($service->getPostAuthor(999999999));
        self::assertNull($service->getPostDate(999999999));
        self::assertNull($service->getPostRights(999999999));
        self::assertNull($service->getComment_rights(999999999));
        self::assertNull($service->getPostFromPostid(999999999));
    }
}
