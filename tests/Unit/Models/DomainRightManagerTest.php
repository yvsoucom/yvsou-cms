<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainRightManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainRightManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_right_record_uses_generated_key_and_boolean_flags(): void
    {
        $right = DomainRightManager::query()->create([
            'domainid' => 'root.1',
            'userid' => '42',
            'bAddchild' => '1',
            'dDelchild' => '0',
            'bHide' => '1',
            'bTrash' => '0',
        ]);

        $fresh = $right->fresh();

        self::assertGreaterThan(0, $fresh->id);
        self::assertSame('id', $fresh->getKeyName());
        self::assertIsInt($fresh->userid);
        self::assertTrue($fresh->bAddchild);
        self::assertFalse($fresh->dDelchild);
        self::assertTrue($fresh->bHide);
        self::assertFalse($fresh->bTrash);
    }
}
