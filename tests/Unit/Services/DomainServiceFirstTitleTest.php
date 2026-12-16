<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Services\\DomainService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class DomainServiceFirstTitleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_the_canonical_original_title(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Original English title',
            'lang' => 30,
            'description' => null,
        ]);

        DB::table('domain_trees')->insert([
            'id' => $dictionaryId,
            'domain_dict_name' => 'Chinese translation',
            'lang' => 1,
            'description' => null,
        ]);

        self::assertSame(
            'Original English title',
            (new DomainService())->get_first_title_by_id($dictionaryId)
        );
    }

    #[Test]
    public function it_returns_an_empty_string_for_a_missing_dictionary(): void
    {
        self::assertSame(
            '',
            (new DomainService())->get_first_title_by_id(999999999)
        );
    }
}
