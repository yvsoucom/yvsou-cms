<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DomainServiceUpdateTreeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_the_canonical_title_without_creating_a_translation_row(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Original English title',
            'lang' => 30,
            'description' => 'Original description',
        ]);

        DB::table('domain_trees')->insert([
            'id' => $dictionaryId,
            'domain_dict_name' => 'Chinese title',
            'lang' => 1,
            'description' => 'Chinese description',
        ]);

        $updated = (new DomainService())->updateDomainTree(
            'Updated English title',
            'Updated English description',
            $dictionaryId,
            30
        );

        self::assertTrue($updated);
        self::assertSame('Updated English title', DB::table('domain_dicts')->where('id', $dictionaryId)->value('title'));
        self::assertSame('Updated English description', DB::table('domain_dicts')->where('id', $dictionaryId)->value('description'));
        self::assertDatabaseMissing('domain_trees', ['id' => $dictionaryId, 'lang' => 30]);
        self::assertSame('Chinese title', DB::table('domain_trees')->where('id', $dictionaryId)->where('lang', 1)->value('domain_dict_name'));
    }

    #[Test]
    public function it_adds_a_missing_translation_using_the_existing_dictionary_id(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Research',
            'lang' => 30,
            'description' => null,
        ]);

        self::assertTrue((new DomainService())->updateDomainTree('研究', '说明', $dictionaryId, 1));

        self::assertDatabaseHas('domain_trees', [
            'id' => $dictionaryId,
            'lang' => 1,
            'domain_dict_name' => '研究',
            'description' => '说明',
        ]);
    }

    #[Test]
    public function it_rejects_a_title_used_by_another_domains_original_title(): void
    {
        $canonicalId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Research',
            'lang' => 30,
            'description' => null,
        ]);
        $otherId = DB::table('domain_dicts')->insertGetId([
            'title' => '研究',
            'lang' => 1,
            'description' => null,
        ]);

        try {
            (new DomainService())->updateDomainTree('Research', null, $otherId, 30);
            self::fail('A title already used by another domain must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('title', $exception->errors());
        }

        self::assertSame('Research', DB::table('domain_dicts')->where('id', $canonicalId)->value('title'));
        self::assertDatabaseMissing('domain_trees', ['id' => $otherId, 'lang' => 30]);
    }

    #[Test]
    public function it_rejects_a_title_used_by_another_domains_translation(): void
    {
        $originalId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Original',
            'lang' => 30,
            'description' => null,
        ]);
        $otherId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Autre',
            'lang' => 2,
            'description' => null,
        ]);
        DB::table('domain_trees')->insert([
            'id' => $originalId,
            'domain_dict_name' => '研究',
            'lang' => 1,
            'description' => null,
        ]);

        $this->expectException(ValidationException::class);
        (new DomainService())->updateDomainTree('研究', null, $otherId, 1);
    }

    #[Test]
    public function it_allows_the_same_text_in_different_languages(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Research',
            'lang' => 30,
            'description' => null,
        ]);

        self::assertTrue((new DomainService())->updateDomainTree('Research', null, $dictionaryId, 1));
        self::assertDatabaseHas('domain_trees', [
            'id' => $dictionaryId,
            'lang' => 1,
            'domain_dict_name' => 'Research',
        ]);
    }

    #[Test]
    public function it_allows_saving_the_existing_title_for_the_same_domain(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Research',
            'lang' => 30,
            'description' => null,
        ]);

        self::assertTrue((new DomainService())->updateDomainTree('Research', null, $dictionaryId, 30));
        self::assertSame('Research', DB::table('domain_dicts')->where('id', $dictionaryId)->value('title'));
    }

    #[Test]
    public function it_reports_when_the_dictionary_does_not_exist(): void
    {
        self::assertFalse((new DomainService())->updateDomainTree('Title', null, 987654321, 30));
    }
}
