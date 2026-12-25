<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\\Feature\\Api;

use App\\Models\\User;
use App\\Services\\ApiTokenService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

final class PluginDelegationIntrospectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_static_plugin_bearer_introspection_fails_closed_without_consuming_delegation(): void
    {
        config(['plugins.credentials.eduplugin' => 'backend-secret']);
        $user = User::query()->create([
            'name' => 'plugin-test',
            'alias_name' => 'plugin-test-' . uniqid(),
            'email' => 'plugin-test-' . uniqid() . '@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
        $token = app(ApiTokenService::class)->issueDelegation($user, 'eduplugin', ['shortcodes.render']);

        $this->withHeaders([
            'Authorization' => 'Bearer backend-secret',
            'X-User-Delegation' => $token,
        ])->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Pragma', 'no-cache');

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $token),
            'type' => 'plugin_delegation',
            'audience' => 'eduplugin',
            'is_revoked' => false,
        ]);
    }

    public function test_unknown_plugin_and_missing_credentials_also_fail_closed(): void
    {
        $this->postJson('/api/v1/plugins/moneyplugin/introspect')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
