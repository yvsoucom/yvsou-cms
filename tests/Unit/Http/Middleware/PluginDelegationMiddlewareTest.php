<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\PluginDelegationMiddleware;
use App\Models\User;
use App\Services\Plugins\DelegatedCredentialIssuer;
use App\Services\Plugins\DelegatedCredentialVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Tests\TestCase;

final class PluginDelegationMiddlewareTest extends TestCase
{
    private string $publicKey;
    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();

        $pair = sodium_crypto_sign_keypair();
        $this->publicKey = sodium_crypto_sign_publickey($pair);
        $this->secretKey = sodium_crypto_sign_secretkey($pair);

        config([
            'plugin_delegation.enabled' => true,
            'plugin_delegation.issuer' => 'https://core.example.test',
            'plugin_delegation.active_kid' => 'test-key',
            'plugin_delegation.private_key' => base64_encode($this->secretKey),
            'plugin_delegation.public_keys' => ['test-key' => base64_encode($this->publicKey)],
            'plugin_delegation.ttl_seconds' => 90,
            'plugin_delegation.plugin_scopes' => ['eduplugin' => ['courses.read']],
        ]);
    }

    public function test_valid_plugin_credential_sets_a_dedicated_request_context_without_authenticating_core_user(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;
        $token = app(DelegatedCredentialIssuer::class)->issue($user, 'eduplugin');
        $request = $this->requestWithToken($token);

        $response = app(PluginDelegationMiddleware::class)->handle(
            $request,
            fn (Request $request) => response()->json([
                'subject' => $request->attributes->get('plugin_delegation')['sub'],
            ]),
            'eduplugin',
            'courses.read',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('42', $response->getData(true)['subject']);
        self::assertNull(Auth::user(), 'Plugin delegation must not populate the Core browser Auth guard.');
    }

    public function test_wrong_plugin_audience_is_rejected(): void
    {
        $token = $this->issueEduCredential();
        $response = app(PluginDelegationMiddleware::class)->handle(
            $this->requestWithToken($token),
            fn () => response()->noContent(),
            'moneyplugin',
            'courses.read',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function test_missing_scope_is_forbidden(): void
    {
        $token = $this->issueEduCredential();
        $response = app(PluginDelegationMiddleware::class)->handle(
            $this->requestWithToken($token),
            fn () => response()->noContent(),
            'eduplugin',
            'courses.write',
        );

        self::assertSame(403, $response->getStatusCode());
    }

    public function test_missing_credential_is_unauthorized(): void
    {
        $response = app(PluginDelegationMiddleware::class)->handle(
            Request::create('/internal/plugins/eduplugin/courses', 'GET'),
            fn () => response()->noContent(),
            'eduplugin',
            'courses.read',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function test_invalid_policy_is_rejected_before_verification(): void
    {
        $response = app(PluginDelegationMiddleware::class)->handle(
            Request::create('/internal/plugins/eduplugin/courses', 'GET'),
            fn () => response()->noContent(),
            '../eduplugin',
            'courses.read',
        );

        self::assertSame(500, $response->getStatusCode());
    }

    private function issueEduCredential(): string
    {
        $user = new User();
        $user->setAttribute('id', 42);

        return app(DelegatedCredentialIssuer::class)->issue($user, 'eduplugin');
    }

    private function requestWithToken(string $token): Request
    {
        return Request::create(
            '/internal/plugins/eduplugin/courses',
            'GET',
            [],
            [],
            [],
            ['HTTP_X_CORE_PLUGIN_DELEGATION' => $token],
        );
    }
}
