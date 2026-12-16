<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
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

    public function test_get_properties_returns_only_an_existing_translation_for_the_active_language(): void
    {
        app()->setLocale('zh');
        $dictionary = DomainDict::query()->create([
            'title' => 'English original title',
            'lang' => 30,
            'description' => 'English original description',
        ]);

        DB::table('domain_trees')->insert([
            'id' => $dictionary->id,
            'domain_dict_name' => '中文翻译',
            'lang' => 1,
            'description' => '中文描述',
        ]);

        $properties = DomainTree::getProperties('root.' . $dictionary->id);

        self::assertCount(1, $properties);
        self::assertSame('中文翻译', $properties->first()->domain_dict_name);
        self::assertSame(1, (int) $properties->first()->lang);
    }

    public function test_get_properties_returns_no_row_when_the_translation_is_missing(): void
    {
        app()->setLocale('zh');
        $dictionary = DomainDict::query()->create([
            'title' => 'English original title',
            'lang' => 30,
            'description' => null,
        ]);

        self::assertCount(0, DomainTree::getProperties('root.' . $dictionary->id));
    }
}
