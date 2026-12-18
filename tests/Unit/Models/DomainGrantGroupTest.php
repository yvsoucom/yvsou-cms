<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainGrantGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainGrantGroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_grant_is_created_with_an_auto_increment_primary_key(): void
    {
        $grant = DomainGrantGroup::query()->create([
            'domainid' => 'root.parent',
            'grant_domain' => 'root.parent.child',
        ]);

        self::assertGreaterThan(0, $grant->id);
        self::assertSame('id', $grant->getKeyName());
        self::assertSame('root.parent.child', $grant->fresh()->grant_domain);
        self::assertSame(hash('sha256', strlen('root.parent').':root.parentroot.parent.child'), $grant->fresh()->grant_pair_hash);
        self::assertSame($grant->id, DomainGrantGroup::query()->findOrFail($grant->id)->id);

        $sameTargetInAnotherDomain = DomainGrantGroup::query()->create([
            'domainid' => 'root.other',
            'grant_domain' => 'root.parent.child',
        ]);

        self::assertNotSame($grant->grant_pair_hash, $sameTargetInAnotherDomain->grant_pair_hash);
    }
    public function test_database_rejects_duplicate_group_grants_for_the_same_domain_and_target(): void
    {
        DomainGrantGroup::query()->create([
            'domainid' => 'root.parent',
            'grant_domain' => 'root.parent.child',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        DomainGrantGroup::query()->create([
            'domainid' => 'root.parent',
            'grant_domain' => 'root.parent.child',
        ]);
    }

}
