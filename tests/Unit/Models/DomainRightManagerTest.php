<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainRightManager;
use Tests\TestCase;

final class DomainRightManagerTest extends TestCase
{
    public function test_right_manager_uses_legacy_table_without_timestamps(): void
    {
        $model = new DomainRightManager();
        self::assertSame('domain_right_managers', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_rights_flags_are_cast_to_booleans(): void
    {
        $model = new DomainRightManager();
        $model->fill([
            'username' => 'alice',
            'domainID' => 'root.1',
            'bAddchild' => 1,
            'dDelchild' => 0,
            'bHide' => '1',
            'bTrash' => '0',
        ]);
        self::assertTrue($model->bAddchild);
        self::assertFalse($model->dDelchild);
        self::assertTrue($model->bHide);
        self::assertFalse($model->bTrash);
    }
}
