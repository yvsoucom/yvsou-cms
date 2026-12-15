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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_properties_returns_only_the_active_language_for_the_group(): void
    {
        app()->setLocale('en');
        $dictionary = DomainDict::query()->create();

        DB::table('domain_trees')->insert([
            [
                'id' => $dictionary->id,
                'domain_dict_name' => 'English title',
                'lang' => 30,
                'description' => 'English description',
            ],
            [
                'id' => $dictionary->id,
                'domain_dict_name' => 'Chinese title',
                'lang' => 1,
                'description' => 'Chinese description',
            ],
        ]);

        $properties = DomainTree::getProperties('root.' . $dictionary->id);

        self::assertCount(1, $properties);
        self::assertSame('English title', $properties->first()->domain_dict_name);
        self::assertSame(30, (int) $properties->first()->lang);
    }
}
