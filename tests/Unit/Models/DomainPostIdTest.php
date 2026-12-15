<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainPostId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainPostIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_post_group_is_not_treated_as_trashed(): void
    {
        self::assertFalse(DomainPostId::isTrashedFor(999999, 'missing-group'));
    }

    public function test_is_trashed_for_reads_the_matching_post_and_group_pair(): void
    {
        $row = DomainPostId::query()->create([
            'postid' => 321,
            'groupid' => 'root.1',
            'lang' => 30,
            'guserid' => 42,
            'gDate' => now(),
            'isTrash' => true,
        ]);

        self::assertTrue(DomainPostId::isTrashedFor(321, 'root.1'));
        self::assertFalse(DomainPostId::isTrashedFor(321, 'root.2'));
        self::assertTrue($row->fresh()->isTrash);
        self::assertIsInt($row->fresh()->postid);
    }
}
