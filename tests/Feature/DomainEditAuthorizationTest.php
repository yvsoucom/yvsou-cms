<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Feature;

use App\\Models\\DomainManager;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class DomainEditAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_admin_cannot_change_a_different_dictionary_id_by_tampering_with_the_hidden_id(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 456,
                'lang' => 1,
                'title' => 'Tampered title',
                'description' => 'Tampered description',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function updating_a_nonexistent_localized_domain_entry_returns_not_found(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('domainview.updatedomain'), [
                'groupid' => 'root.123',
                'id' => 123,
                'lang' => 1,
                'title' => 'Missing translation',
                'description' => null,
            ])
            ->assertNotFound();
    }

    #[Test]
    public function a_user_with_the_domain_write_bit_is_granted_the_legacy_write_permission_name(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $user->id,
            'domainid' => 'writable-domain',
            'm_type' => 'c',
            'any_user_rights' => 8,
            'cDate' => now(),
        ]);

        self::assertTrue($user->canDomainRights('writable-domain', 'WRITE'));
    }

    #[Test]
    public function a_user_without_the_domain_write_bit_is_not_granted_write_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $user->id,
            'domainid' => 'read-only-domain',
            'm_type' => 'c',
            'any_user_rights' => 4,
            'cDate' => now(),
        ]);

        self::assertFalse($user->canDomainRights('read-only-domain', 'WRITE'));
    }
}
