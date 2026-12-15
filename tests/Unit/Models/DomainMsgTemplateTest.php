<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainMsgTemplate;
use Tests\TestCase;

final class DomainMsgTemplateTest extends TestCase
{
    public function test_template_model_maps_its_legacy_table_and_primary_key(): void
    {
        $model = new DomainMsgTemplate();
        self::assertSame('domain_msg_templates', $model->getTable());
        self::assertSame('t_id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_template_content_fields_are_mass_assignable(): void
    {
        $model = new DomainMsgTemplate();
        $model->fill(['user' => 'alice', 'groupid' => 'root.1', 'msgText' => 'Welcome']);
        self::assertSame('alice', $model->user);
        self::assertSame('root.1', $model->groupid);
        self::assertSame('Welcome', $model->msgText);
        self::assertSame(['user', 'groupid', 'msgText'], $model->getFillable());
    }
}
