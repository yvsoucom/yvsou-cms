<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainUserSearchKey;
use Tests\TestCase;

final class DomainUserSearchKeyTest extends TestCase
{
    public function test_user_search_key_model_maps_table_and_incrementing_key(): void
    {
        $model = new DomainUserSearchKey();
        self::assertSame('domain_user_search_keys', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_user_language_and_search_frequency_are_cast_to_integers(): void
    {
        $model = new DomainUserSearchKey();
        $model->fill(['userid' => '27', 'lang' => '30', 'keyword' => 'laravel', 'numbers' => '4']);
        self::assertSame(27, $model->userid);
        self::assertSame(30, $model->lang);
        self::assertSame(4, $model->numbers);
        self::assertSame('laravel', $model->keyword);
    }
}
