<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DscloudMsgType;
use Tests\TestCase;

final class DscloudMsgTypeTest extends TestCase
{
    public function test_message_type_uses_its_domain_identifier_as_primary_key(): void
    {
        $model = new DscloudMsgType();
        self::assertSame('dscloud_msg_types', $model->getTable());
        self::assertSame('msgtype', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_optional_message_model_identifier_is_cast_to_integer(): void
    {
        $model = new DscloudMsgType();
        $model->fill(['msgname' => 'comment', 'msgModelID' => '42']);
        self::assertSame('comment', $model->msgname);
        self::assertSame(42, $model->msgModelID);
    }
}
