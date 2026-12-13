<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainMembershipBlockSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_member_cannot_remove_the_block_and_rejoin_a_public_domain(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $blocked = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'domainid' => 'blocked-public.example',
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainName::query()->create([
            'userid' => $blocked->id,
            'domainid' => 'blocked-public.example',
            'checked' => 1,
            'rights' => false,
            'name4group' => $blocked->alias_name,
        ]);

        $token = app(ApiTokenService::class)->issue(
            $blocked,
            'user',
            ['domains.members'],
            'blocked-member-test'
        );

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->deleteJson('/api/v1/domains/blocked-public.example/membership')
            ->assertForbidden();

        $this->assertDatabaseHas('domain_names', [
            'userid' => $blocked->id,
            'domainid' => 'blocked-public.example',
            'checked' => 1,
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/domains/blocked-public.example/membership')
            ->assertForbidden();
    }
}
