<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\Cache;
use Tests\\TestCase;

final class CacheTest extends TestCase
{
    public function test_cache_model_maps_the_non_incrementing_cache_table(): void
    {
        $model = new Cache();
        self::assertSame('cache', $model->getTable());
        self::assertSame('key', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_cache_expiration_is_cast_and_value_is_mass_assignable(): void
    {
        $model = new Cache();
        $model->forceFill(['key' => 'page:home', 'value' => 'cached-body', 'expiration' => '1760000000']);
        self::assertSame('page:home', $model->getKey());
        self::assertSame('cached-body', $model->value);
        self::assertSame(1760000000, $model->expiration);
        self::assertSame(['value', 'expiration'], $model->getFillable());
    }
}
