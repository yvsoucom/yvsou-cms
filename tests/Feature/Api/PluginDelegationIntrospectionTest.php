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
use App\Services\PluginInstanceCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PluginDelegationIntrospectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_instance_secret_authenticates_and_consumes_matching_delegation_once(): void
    {
        $user = $this->makeUser();
        $instanceId = 'inst-edu-0001';
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        app(PluginInstanceCredentialService::class)->register('eduplugin', $instanceId, 'https://eduplugin.example.test');
        app(\App\Services\PluginInstanceRegistry::class)->setEnabled('eduplugin', $instanceId, true);
        $delegation = app(ApiTokenService::class)->issueDelegation($user, 'eduplugin', ['shortcodes.render'], $instanceId);

        $this->withHeaders([
            'X-Plugin-Instance-ID' => $instanceId,
            'X-Plugin-Instance-Secret' => $secret,
        ])->withToken($delegation)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.audience', 'eduplugin')
            ->assertJsonPath('data.subject_id', $user->id)
            ->assertJsonPath('data.instance_id', $instanceId)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->withHeaders([
            'X-Plugin-Instance-ID' => $instanceId,
            'X-Plugin-Instance-Secret' => $secret,
        ])->withToken($delegation)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertUnauthorized();
    }

    public function test_bearer_only_introspection_fails_without_consuming_the_delegation(): void
    {
        $user = $this->makeUser();
        $credential = app(ApiTokenService::class)->issueDelegation($user, 'eduplugin', ['shortcodes.render'], 'inst-edu-0001');

        $this->withToken($credential)
            ->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
            'type' => 'plugin_delegation',
            'audience' => 'eduplugin',
            'is_revoked' => false,
        ]);
    }

    public function test_wrong_instance_plugin_or_secret_cannot_authenticate(): void
    {
        $user = $this->makeUser();
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        app(PluginInstanceCredentialService::class)->register('eduplugin', 'inst-edu-0001', 'https://eduplugin.example.test');
        app(\App\Services\PluginInstanceRegistry::class)->setEnabled('eduplugin', 'inst-edu-0001', true);
        $delegation = app(ApiTokenService::class)->issueDelegation($user, 'eduplugin', ['shortcodes.render'], 'inst-edu-0001');

        $this->withHeaders([
            'X-Plugin-Instance-ID' => 'inst-edu-0002',
            'X-Plugin-Instance-Secret' => $secret,
        ])->withToken($delegation)->postJson('/api/v1/plugins/eduplugin/introspect')->assertUnauthorized();

        $this->withHeaders([
            'X-Plugin-Instance-ID' => 'inst-edu-0001',
            'X-Plugin-Instance-Secret' => $secret,
        ])->withToken($delegation)->postJson('/api/v1/plugins/moneyplugin/introspect')->assertUnauthorized();

        $this->withHeaders([
            'X-Plugin-Instance-ID' => 'inst-edu-0001',
            'X-Plugin-Instance-Secret' => str_repeat('x', 43),
        ])->withToken($delegation)->postJson('/api/v1/plugins/eduplugin/introspect')->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $delegation),
            'is_revoked' => false,
        ]);
    }

    public function test_rotation_invalidates_old_secret_and_revocation_invalidates_new_secret(): void
    {
        $credentials = app(PluginInstanceCredentialService::class);
        $old = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $new = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $credentials->register('eduplugin', 'inst-edu-0001', 'https://eduplugin.example.test');
        app(\App\Services\PluginInstanceRegistry::class)->setEnabled('eduplugin', 'inst-edu-0001', true);
        $new = $credentials->rotate('eduplugin', 'inst-edu-0001');

        self::assertFalse($credentials->authenticate('eduplugin', 'inst-edu-0001', $old));
        self::assertFalse($credentials->authenticate('eduplugin', 'inst-edu-0001', $new));
        app(\App\Services\PluginInstanceRegistry::class)->setEnabled('eduplugin', 'inst-edu-0001', true);
        self::assertTrue($credentials->authenticate('eduplugin', 'inst-edu-0001', $new));

        $credentials->revoke('eduplugin', 'inst-edu-0001');
        self::assertFalse($credentials->authenticate('eduplugin', 'inst-edu-0001', $new));
    }

    public function test_spoofed_forwarded_certificate_headers_do_not_authenticate_without_instance_secret(): void
    {
        $user = $this->makeUser();
        $credential = app(ApiTokenService::class)->issueDelegation($user, 'eduplugin', ['shortcodes.render'], 'inst-edu-0001');

        $this->withToken($credential)->withHeaders([
            'X-Plugin-ID' => 'eduplugin',
            'X-Client-Cert' => 'CN=eduplugin',
            'X-Forwarded-Client-Cert' => 'Hash=trusted;Subject="CN=eduplugin"',
            'X-SSL-Client-Verify' => 'SUCCESS',
        ])->postJson('/api/v1/plugins/eduplugin/introspect')->assertUnauthorized();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $credential),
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
