<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DscloudMsgModel;
use Tests\TestCase;

final class DscloudMsgModelTest extends TestCase
{
    public function test_message_model_uses_its_domain_primary_key(): void
    {
        $model = new DscloudMsgModel();
        self::assertSame('dscloud_msg_models', $model->getTable());
        self::assertSame('msgtypeID', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_message_model_number_is_cast_to_integer(): void
    {
        $model = new DscloudMsgModel();
        $model->fill(['msgModelName' => 'comment-template', 'msgModel' => '7']);
        self::assertSame('comment-template', $model->msgModelName);
        self::assertSame(7, $model->msgModel);
    }
}
