<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainGrantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainGrantUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_grant_persists_with_an_integer_user_id_and_generated_key(): void
    {
        $grant = DomainGrantUser::query()->create([
            'domainid' => 'root.private',
            'userid' => '81',
        ]);

        self::assertGreaterThan(0, $grant->id);
        self::assertSame('id', $grant->getKeyName());
        self::assertIsInt($grant->fresh()->userid);
        self::assertSame(81, $grant->fresh()->userid);
    }
    public function test_database_rejects_duplicate_user_grants_for_the_same_domain_and_user(): void
    {
        DomainGrantUser::query()->create([
            'domainid' => 'root.private',
            'userid' => 81,
        ]);

        $this->expectException(\\Illuminate\\Database\\QueryException::class);

        DomainGrantUser::query()->create([
            'domainid' => 'root.private',
            'userid' => 81,
        ]);
    }

}
