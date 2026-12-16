<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Models\\User;
use App\\Services\\DomainService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class DomainServiceCreateTreeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_domain_with_a_required_original_title_and_no_empty_translation_rows(): void
    {
        $this->actingAs(User::factory()->create());

        $groupId = (new DomainService())->insertDomainTree('0', [
            'en' => 'New domain',
            'zh' => '',
            'ja' => '',
        ], []);

        $domainId = (int) basename(str_replace('.', '/', $groupId));

        self::assertSame('New domain', DB::table('domain_dicts')->where('id', $domainId)->value('title'));
        self::assertSame(30, (int) DB::table('domain_dicts')->where('id', $domainId)->value('lang'));
        self::assertDatabaseMissing('domain_trees', ['id' => $domainId, 'lang' => 30]);
        self::assertSame(0, DB::table('domain_trees')->where('id', $domainId)->count());
        self::assertDatabaseHas('domain_title_registry', [
            'domain_id' => $domainId,
            'lang' => 30,
            'normalized_title' => 'new domain',
        ]);
    }

    #[Test]
    public function it_rejects_creation_without_an_original_title(): void
    {
        $this->actingAs(User::factory()->create());

        try {
            (new DomainService())->insertDomainTree('0', ['en' => '  ', 'zh' => '翻译'], []);
            self::fail('A non-empty original title is mandatory.');
        } catch (\\Symfony\\Component\\HttpKernel\\Exception\\HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
    }

    #[Test]
    public function it_rejects_a_new_original_title_already_used_by_a_translation(): void
    {
        $this->actingAs(User::factory()->create());

        $existingId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Existing',
            'lang' => 30,
            'description' => null,
        ]);
        DB::table('domain_trees')->insert([
            'id' => $existingId,
            'domain_dict_name' => 'Duplicate',
            'lang' => 1,
            'description' => null,
        ]);

        try {
            (new DomainService())->insertDomainTree('0', ['zh' => 'Duplicate'], []);
            self::fail('A title already used by another domain must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('title', $exception->errors());
        }
    }
}
