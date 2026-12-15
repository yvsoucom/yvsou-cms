<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainIdManage;
use Tests\TestCase;

final class DomainIdManageTest extends TestCase
{
    public function test_domain_id_manager_uses_the_legacy_management_table(): void
    {
        $model = new DomainIdManage();
        self::assertSame('domain_id_manages', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_dictionary_and_user_identifiers_are_cast_to_integers(): void
    {
        $model = new DomainIdManage();
        $model->fill(['m_type' => 'owner', 'dictid' => '120', 'userid' => '42']);

        self::assertSame('owner', $model->m_type);
        self::assertSame(120, $model->dictid);
        self::assertSame(42, $model->userid);
        self::assertContains('dictid', $model->getFillable());
        self::assertContains('userid', $model->getFillable());
    }
}
