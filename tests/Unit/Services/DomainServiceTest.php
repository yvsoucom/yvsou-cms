<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_title_for_the_requested_language(): void
    {
        DB::table('domain_trees')->insert([
            'id' => 81001,
            'domain_dict_name' => 'English domain title',
            'lang' => 30,
            'description' => 'English description',
        ]);

        $service = new DomainService();

        self::assertSame('English domain title', $service->get_title_by_id(81001, 30));
        self::assertSame('English description', $service->get_titledescription_by_id(81001, 30));
    }

    public function test_it_returns_null_when_no_localized_domain_entry_exists(): void
    {
        $service = new DomainService();

        self::assertNull($service->get_title_by_id(999999, 30));
        self::assertNull($service->get_titledescription_by_id(999999, 30));
    }

    public function test_child_creation_requires_every_ancestor_to_remain_active_under_lock(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => true, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        $method = new \\ReflectionMethod(DomainService::class, 'lockActiveParentPathForChildCreation');

        try {
            $method->invoke(new DomainService(), 'root.1');
            self::fail('A child must not be created beneath a trashed ancestor.');
        } catch (\\ReflectionException $exception) {
            throw $exception;
        } catch (\\Throwable $exception) {
            self::assertSame(404, (int) $exception->getCode());
        }
    }

    public function test_child_creation_accepts_an_active_locked_parent_path(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        $method = new \\ReflectionMethod(DomainService::class, 'lockActiveParentPathForChildCreation');
        $method->invoke(new DomainService(), 'root.1');

        self::assertTrue(true);
    }

    public function test_it_returns_child_ids_for_the_normalized_domain_id(): void
    {
        DB::table('domain_managers')->insert([
            ['userid' => 1, 'domainid' => 'root', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1.1001', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.1.1002', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.2', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
            ['userid' => 1, 'domainid' => 'root.2.2001', 'm_type' => 'c', 'bTrash' => false, 'cDate' => now()],
        ]);

        DB::table('domain_tree_child_ids')->insert([
            ['domainid' => 'root.1', 'child_id' => 1001],
            ['domainid' => 'root.1', 'child_id' => 1002],
            ['domainid' => 'root.2', 'child_id' => 2001],
        ]);

        self::assertSame(
            ['1001', '1002'],
            (new DomainService())->get_children_by_groupid(' root.1 ')
        );
    }
}
