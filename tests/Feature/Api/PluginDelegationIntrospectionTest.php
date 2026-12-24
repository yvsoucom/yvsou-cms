<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PluginDelegationIntrospectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_bearer_only_introspection_fails_closed_without_consuming_the_delegation(): void
    {
        $user = $this->makeUser();
        $credential = app(ApiTokenService::class)->issueDelegation(
            $user,
            'eduplugin',
            ['shortcodes.render']
        );

        $this->withToken($credential)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Pragma', 'no-cache');

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
            'type' => 'plugin_delegation',
            'audience' => 'eduplugin',
            'is_revoked' => false,
        ]);
    }

    public function test_plugin_delegation_cannot_authenticate_as_a_normal_core_api_token(): void
    {
        $user = $this->makeUser();
        $credential = app(ApiTokenService::class)->issueDelegation(
            $user,
            'eduplugin',
            ['shortcodes.render']
        );

        $this->withToken($credential)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
            'type' => 'plugin_delegation',
            'is_revoked' => false,
        ]);
    }

    public function test_spoofed_forwarded_certificate_and_plugin_headers_do_not_authenticate_a_plugin(): void
    {
        $user = $this->makeUser();
        $credential = app(ApiTokenService::class)->issueDelegation(
            $user,
            'eduplugin',
            ['shortcodes.render']
        );

        $this->withToken($credential)
            ->withHeaders([
                'X-Plugin-ID' => 'eduplugin',
                'X-Client-Cert' => 'CN=eduplugin',
                'X-Forwarded-Client-Cert' => 'Hash=trusted;Subject="CN=eduplugin"',
                'X-SSL-Client-Verify' => 'SUCCESS',
            ])
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
            'type' => 'plugin_delegation',
            'audience' => 'eduplugin',
            'is_revoked' => false,
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'plugin-delegation-'.uniqid(),
            'alias_name' => 'plugin-delegation-alias-'.uniqid(),
            'email' => 'plugin-delegation-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
