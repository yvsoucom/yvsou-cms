<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\DomainManager;
use App\Models\User;
use App\Services\DomainAdministrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainAdministrationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_update_domain_settings_through_the_service(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'service-update-domain',
            'm_type' => 'c',
            'bTrash' => false,
            'bHide' => false,
            'cDate' => now(),
        ]);

        $result = app(DomainAdministrationService::class)->updateSettings(
            $owner,
            'service-update-domain',
            ['bHide' => true]
        );

        self::assertSame('updated', $result['outcome']);
        self::assertTrue((bool) $result['domain']->bHide);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => 'service-update-domain',
            'bHide' => true,
        ]);
    }

    public function test_non_owner_cannot_update_domain_settings_through_the_service(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'service-forbidden-domain',
            'm_type' => 'c',
            'bTrash' => false,
            'bHide' => false,
            'cDate' => now(),
        ]);

        $result = app(DomainAdministrationService::class)->updateSettings(
            $other,
            'service-forbidden-domain',
            ['bHide' => true]
        );

        self::assertSame('forbidden', $result['outcome']);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => 'service-forbidden-domain',
            'bHide' => false,
        ]);
    }

    public function test_trashed_domain_cannot_be_updated(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'service-trashed-domain',
            'm_type' => 'c',
            'bTrash' => true,
            'bHide' => false,
            'cDate' => now(),
        ]);

        $result = app(DomainAdministrationService::class)->updateSettings(
            $owner,
            'service-trashed-domain',
            ['bHide' => true]
        );

        self::assertSame('not_found', $result['outcome']);
        $this->assertDatabaseHas('domain_managers', [
            'domainid' => 'service-trashed-domain',
            'bHide' => false,
        ]);
    }
}
