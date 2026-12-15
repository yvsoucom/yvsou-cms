<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainManager;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainApiBoundaryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_list_identifier_resolves_show_endpoint_by_domainid(): void
    {
        $owner = User::factory()->create();
        $this->makeDomain($owner, 'api-domain.example');

        $list = $this->getJson('/api/v1/domains')->assertOk();
        $this->assertSame(
            'api-domain.example',
            $list->json('data.data.0.domainid')
        );

        $this->getJson('/api/v1/domains/api-domain.example')
            ->assertOk()
            ->assertJsonPath('data.domainid', 'api-domain.example');
    }

    public function test_owner_can_update_domain_by_domainid_but_cannot_change_internal_type_or_trash_state(): void
    {
        $owner = User::factory()->create();
        $domain = $this->makeDomain($owner, 'owned-domain.example');
        $token = $this->token($owner);

        $this->withToken($token)
            ->patchJson('/api/v1/domains/owned-domain.example', [
                'any_user_rights' => 7,
                'm_type' => 'm',
                'bTrash' => true,
            ])
            ->assertOk();

        $domain->refresh();
        $this->assertSame(7, (int) $domain->any_user_rights);
        $this->assertSame('c', $domain->m_type);
        $this->assertFalse((bool) $domain->bTrash);
    }

    public function test_non_owner_cannot_update_or_trash_another_users_domain(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $domain = $this->makeDomain($owner, 'private-domain.example');
        $token = $this->token($outsider);

        $this->withToken($token)
            ->patchJson('/api/v1/domains/private-domain.example', ['bHide' => true])
            ->assertForbidden();

        $this->withToken($token)
            ->deleteJson('/api/v1/domains/private-domain.example')
            ->assertForbidden();

        $this->assertFalse((bool) $domain->fresh()->bTrash);
    }

    public function test_domain_creation_ignores_caller_supplied_trash_state(): void
    {
        $owner = User::factory()->create();
        $token = $this->token($owner);

        $response = $this->withToken($token)
            ->postJson('/api/v1/domains', [
                'domainid' => 'new-domain.example',
                'bTrash' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.domainid', 'new-domain.example');

        $this->assertDatabaseHas('domain_managers', [
            'id' => $response->json('data.id'),
            'domainid' => 'new-domain.example',
            'userid' => $owner->id,
            'm_type' => 'c',
            'bTrash' => 0,
        ]);
    }

    private function makeDomain(User $owner, string $domainId): DomainManager
    {
        return DomainManager::query()->create([
            'domainid' => $domainId,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue(
            $user,
            'user',
            ['domains.read', 'domains.write'],
            'domain-boundary-test'
        );
    }
}
