<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Services\\SearchService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class SearchServiceDomainTitleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_searches_canonical_fallback_titles_and_current_language_translations(): void
    {
        $domainId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Canonical Fallback',
            'lang' => 30,
            'description' => null,
        ]);

        DB::table('domain_trees')->insert([
            'id' => $domainId,
            'domain_dict_name' => '研究',
            'lang' => 1,
            'description' => null,
        ]);

        $service = new SearchService();

        self::assertContains($domainId, $service->getDomainIdsFromDirkey('Canonical Fallback', 1));
        self::assertContains($domainId, $service->getDomainIdsFromDirkey('研究', 1));
    }
}
