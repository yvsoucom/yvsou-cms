<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_uses_the_actual_integer_primary_key_from_the_schema(): void
    {
        $manager = DomainManager::query()->create([
            'domainid' => 'root.1',
            'userid' => 10,
            'm_type' => 'c',
            'cDate' => now(),
        ]);

        self::assertSame('id', $manager->getKeyName());
        self::assertSame($manager->id, $manager->fresh()->getKey());
        self::assertSame($manager->id, DomainManager::query()->findOrFail($manager->id)->id);
    }

    public function test_visibility_helpers_update_only_the_requested_domain(): void
    {
        DomainManager::query()->create([
            'domainid' => 'root.public',
            'userid' => 10,
            'm_type' => 'c',
            'cDate' => now(),
            'bHide' => false,
        ]);
        DomainManager::query()->create([
            'domainid' => 'root.other',
            'userid' => 11,
            'm_type' => 'c',
            'cDate' => now(),
            'bHide' => false,
        ]);

        self::assertTrue(DomainManager::setPrivate('root.public'));
        self::assertTrue(DomainManager::setPublic('root.public'));
        self::assertFalse(DomainManager::query()->where('domainid', 'root.public')->value('bHide'));
        self::assertFalse(DomainManager::query()->where('domainid', 'root.other')->value('bHide'));
        self::assertContains(DomainManager::getFirstGroupid(), ['root.public', 'root.other']);
    }
}
