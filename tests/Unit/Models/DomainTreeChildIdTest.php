<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainTreeChildId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainTreeChildIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_child_id_is_cast_to_an_integer_and_persisted_with_its_domain(): void
    {
        $row = DomainTreeChildId::query()->create([
            'child_id' => '1234',
            'domainid' => 'root.parent',
        ]);

        $fresh = $row->fresh();

        self::assertIsInt($fresh->child_id);
        self::assertSame(1234, $fresh->child_id);
        self::assertSame('root.parent', $fresh->domainid);
    }
}
