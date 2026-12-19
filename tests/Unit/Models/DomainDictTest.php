<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainDict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainDictTest extends TestCase
{
    use RefreshDatabase;

    public function test_dictionary_stores_its_original_title_and_resolves_only_optional_translation_entries(): void
    {
        $dictionary = DomainDict::query()->create([
            'title' => 'Original English title',
            'lang' => 30,
            'description' => 'Original description',
        ]);

        DB::table('domain_trees')->insert([
            'id' => $dictionary->id,
            'domain_dict_name' => '中文标题',
            'lang' => 1,
            'description' => '中文描述',
        ]);

        $entries = $dictionary->entries()->orderBy('lang')->get();

        self::assertSame('Original English title', $dictionary->title);
        self::assertSame(30, (int) $dictionary->lang);
        self::assertCount(1, $entries);
        self::assertSame(['中文标题'], $entries->pluck('domain_dict_name')->all());
    }
}
