<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Services\\DomainService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class DomainServiceUpdateTreeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_only_the_requested_language_entry(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([]);

        DB::table('domain_trees')->insert([
            [
                'id' => $dictionaryId,
                'domain_dict_name' => 'English title',
                'lang' => 1,
                'description' => 'English description',
            ],
            [
                'id' => $dictionaryId,
                'domain_dict_name' => 'Chinese title',
                'lang' => 2,
                'description' => 'Chinese description',
            ],
        ]);

        $updated = (new DomainService())->updateDomainTree(
            'Updated English title',
            'Updated English description',
            $dictionaryId,
            1
        );

        self::assertTrue($updated);
        self::assertSame(
            'Updated English title',
            DB::table('domain_trees')->where('id', $dictionaryId)->where('lang', 1)->value('domain_dict_name')
        );
        self::assertSame(
            'Updated English description',
            DB::table('domain_trees')->where('id', $dictionaryId)->where('lang', 1)->value('description')
        );
        self::assertSame(
            'Chinese title',
            DB::table('domain_trees')->where('id', $dictionaryId)->where('lang', 2)->value('domain_dict_name')
        );
        self::assertSame(
            'Chinese description',
            DB::table('domain_trees')->where('id', $dictionaryId)->where('lang', 2)->value('description')
        );
    }

    #[Test]
    public function it_reports_when_the_requested_language_entry_does_not_exist(): void
    {
        self::assertFalse(
            (new DomainService())->updateDomainTree('Title', null, 987654321, 1)
        );
    }
}
