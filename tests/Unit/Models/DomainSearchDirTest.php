<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainSearchDir;
use Tests\TestCase;

final class DomainSearchDirTest extends TestCase
{
    public function test_search_directory_model_maps_table_and_incrementing_key(): void
    {
        $model = new DomainSearchDir();
        self::assertSame('domain_search_dirs', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertTrue($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_language_and_directory_counts_are_integers(): void
    {
        $model = new DomainSearchDir();
        $model->fill(['lang' => '30', 'directory' => 'research', 'numbers' => '12']);
        self::assertSame(30, $model->lang);
        self::assertSame(12, $model->numbers);
        self::assertSame('research', $model->directory);
    }
}
