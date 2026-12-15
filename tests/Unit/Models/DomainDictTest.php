<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainDict;
use App\Models\DomainTree;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

final class DomainDictTest extends TestCase
{
    public function test_domain_dictionary_uses_its_dictionary_table_and_default_key(): void
    {
        $dictionary = new DomainDict();

        self::assertSame('domain_dicts', $dictionary->getTable());
        self::assertSame('id', $dictionary->getKeyName());
        self::assertTrue($dictionary->usesTimestamps());
    }

    public function test_entries_relation_targets_domain_tree_ids(): void
    {
        $relation = (new DomainDict())->entries();

        self::assertInstanceOf(HasMany::class, $relation);
        self::assertInstanceOf(DomainTree::class, $relation->getRelated());
        self::assertSame('id', $relation->getForeignKeyName());
        self::assertSame('id', $relation->getLocalKeyName());
    }
}
