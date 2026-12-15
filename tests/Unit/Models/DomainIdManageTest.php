<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainIdManage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainIdManageTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_id_management_record_persists_with_generated_id_and_casts(): void
    {
        $record = DomainIdManage::query()->create([
            'userid' => '17',
            'dictid' => '9001',
            'm_type' => 'c',
        ]);

        $fresh = $record->fresh();

        self::assertGreaterThan(0, $fresh->id);
        self::assertIsInt($fresh->userid);
        self::assertIsInt($fresh->dictid);
        self::assertSame(17, $fresh->userid);
        self::assertSame(9001, $fresh->dictid);
        self::assertSame('c', $fresh->m_type);
    }
}
