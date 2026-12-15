<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ConstantService;
use App\Services\PagelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PagelineServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_recent_non_trashed_post_groups_for_the_active_language(): void
    {
        app()->setLocale('en');
        $originalLimit = ConstantService::$slen;
        ConstantService::$slen = 2;

        DB::table('domain_post_ids')->insert([
            [
                'postid' => 101,
                'groupid' => 'root.old',
                'lang' => 30,
                'guserid' => 1,
                'gDate' => '2026-01-01 00:00:00',
                'isTrash' => 0,
            ],
            [
                'postid' => 102,
                'groupid' => 'root.new',
                'lang' => 30,
                'guserid' => 1,
                'gDate' => '2026-01-03 00:00:00',
                'isTrash' => 0,
            ],
            [
                'postid' => 103,
                'groupid' => 'root.other-language',
                'lang' => 1,
                'guserid' => 1,
                'gDate' => '2026-01-04 00:00:00',
                'isTrash' => 0,
            ],
            [
                'postid' => 104,
                'groupid' => 'root.trashed',
                'lang' => 30,
                'guserid' => 1,
                'gDate' => '2026-01-05 00:00:00',
                'isTrash' => 1,
            ],
            [
                'postid' => 105,
                'groupid' => 'root.middle',
                'lang' => 30,
                'guserid' => 1,
                'gDate' => '2026-01-02 00:00:00',
                'isTrash' => 0,
            ],
        ]);

        try {
            $rows = app(PagelineService::class)->getPagelines();

            self::assertSame([102, 105], $rows->pluck('postid')->all());
            self::assertSame(['root.new', 'root.middle'], $rows->pluck('groupid')->all());
        } finally {
            ConstantService::$slen = $originalLimit;
        }
    }
}
