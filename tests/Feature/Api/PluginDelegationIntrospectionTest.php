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

    public function test_delegation_is_returned_only_to_its_exact_plugin_audience_and_consumed_once(): void
    {
        $user = $this->makeUser();
        $service = app(ApiTokenService::class);
        $credential = $service->issueDelegation($user, 'eduplugin', ['shortcodes.render']);

        // A wrong-audience attempt must not consume a credential intended for
        // another plugin instance.
        $this->withToken($credential)
            ->postJson('/api/v1/plugins/moneyplugin/introspect')
            ->assertUnauthorized();

        $this->withToken($credential)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertOk()
            ->assertJsonPath('data.subject_id', $user->id)
            ->assertJsonPath('data.audience', 'eduplugin')
            ->assertJsonPath('data.scopes.0', 'shortcodes.render')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Pragma', 'no-cache');

        // Introspection is one-shot: a replay cannot recover the user claims.
        $this->withToken($credential)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
            'type' => 'plugin_delegation',
            'audience' => 'eduplugin',
            'is_revoked' => true,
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

        // The failed ordinary-token authentication must not consume the
        // plugin credential; the intended audience can still introspect it.
        $this->withToken($credential)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertOk()
            ->assertJsonPath('data.subject_id', $user->id);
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
