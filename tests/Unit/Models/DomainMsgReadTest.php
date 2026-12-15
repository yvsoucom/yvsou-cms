<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\DomainMsgRead;
use Carbon\\Carbon;
use Tests\\TestCase;

final class DomainMsgReadTest extends TestCase
{
    public function test_message_read_model_uses_a_composite_legacy_identity_without_timestamps(): void
    {
        $model = new DomainMsgRead();
        self::assertSame('domain_msg_reads', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_message_read_date_and_language_are_cast_but_only_readtime_is_fillable(): void
    {
        $model = new DomainMsgRead();
        $model->fill(['readtime' => '2026-05-06 07:08:09', 'lang' => '30']);
        self::assertInstanceOf(Carbon::class, $model->readtime);
        self::assertSame('2026-05-06 07:08:09', $model->readtime->format('Y-m-d H:i:s'));
        self::assertSame(['readtime'], $model->getFillable());
        self::assertNull($model->getAttribute('lang'));
    }
}
