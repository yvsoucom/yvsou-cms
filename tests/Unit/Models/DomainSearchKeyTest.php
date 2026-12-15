<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainSearchKey;
use Tests\TestCase;

final class DomainSearchKeyTest extends TestCase
{
    public function test_search_key_model_maps_table_and_incrementing_key(): void
    {
        $model = new DomainSearchKey();
        self::assertSame('domain_search_keys', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_keyword_language_and_frequency_are_cast_and_fillable(): void
    {
        $model = new DomainSearchKey();
        $model->fill(['lang' => '30', 'keyword' => 'distributed systems', 'numbers' => '8']);
        self::assertSame(30, $model->lang);
        self::assertSame('distributed systems', $model->keyword);
        self::assertSame(8, $model->numbers);
        self::assertSame(['lang', 'keyword', 'numbers'], $model->getFillable());
    }
}
