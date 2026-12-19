<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SearchServiceDomainTitleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_uses_current_language_translation_matches_before_original_title_fallback(): void
    {
        $translatedDomainId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Canonical English title',
            'lang' => 30,
            'description' => null,
        ]);

        DB::table('domain_trees')->insert([
            'id' => $translatedDomainId,
            'domain_dict_name' => '研究',
            'lang' => 1,
            'description' => null,
        ]);

        $fallbackDomainId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Fallback English title',
            'lang' => 30,
            'description' => null,
        ]);

        $service = new SearchService();

        self::assertContains($translatedDomainId, $service->getDomainIdsFromDirkey('研究', 1));
        self::assertContains(
            $translatedDomainId,
            $service->getDomainIdsFromDirkey('Canonical English title', 1),
            'The original title is searched when the translated-title query has no matches.'
        );
        self::assertContains($fallbackDomainId, $service->getDomainIdsFromDirkey('Fallback English title', 1));
    }
}
