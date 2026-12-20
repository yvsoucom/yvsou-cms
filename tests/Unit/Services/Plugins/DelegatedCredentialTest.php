<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Models\User;
use App\Services\Plugins\DelegatedCredentialIssuer;
use RuntimeException;
use Tests\TestCase;

final class DelegatedCredentialTest extends TestCase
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
            'plugin_delegation.active_kid' => 'test-2026',
            'plugin_delegation.private_key' => base64_encode($this->secretKey),
            'plugin_delegation.public_keys' => ['test-2026' => base64_encode($this->publicKey)],
            'plugin_delegation.ttl_seconds' => 90,
            'plugin_delegation.plugin_scopes' => ['eduplugin' => ['courses.read', 'courses.enroll']],
        ]);
    }

    public function test_it_issues_a_plugin_bound_short_lived_credential_with_core_owned_scopes(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;
        $user->exists = true;

        $token = (new DelegatedCredentialIssuer())->issue($user, 'eduplugin');
        $claims = (new DelegatedCredentialVerifier())->verify($token, 'eduplugin', 'courses.read');

        self::assertIsArray($claims);
        self::assertSame('42', $claims['sub']);
        self::assertSame('eduplugin', $claims['aud']);
        self::assertSame('https://core.example.test', $claims['iss']);
        self::assertSame(['courses.read', 'courses.enroll'], $claims['scope']);
        self::assertLessThanOrEqual(120, $claims['exp'] - $claims['iat']);
    }

    public function test_it_rejects_wrong_audience_missing_scope_and_tampered_signature(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;
        $token = (new DelegatedCredentialIssuer())->issue($user, 'eduplugin');
        $verifier = new DelegatedCredentialVerifier();

        self::assertNull($verifier->verify($token, 'moneyplugin'));
        self::assertNull($verifier->verify($token, 'eduplugin', 'payments.write'));

        [$payload, $signature] = explode('.', $token, 2);
        $tampered = $payload . 'A.' . $signature;
        self::assertNull($verifier->verify($tampered, 'eduplugin'));
    }

    public function test_issuance_is_fail_closed_when_disabled(): void
    {
        config(['plugin_delegation.enabled' => false]);
        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;

        $this->expectException(RuntimeException::class);
        (new DelegatedCredentialIssuer())->issue($user, 'eduplugin');
    }

    public function test_issuer_rejects_unconfigured_plugin_scopes(): void
    {
        config(['plugin_delegation.plugin_scopes' => ['eduplugin' => []]]);
        $user = new User();
        $user->setAttribute('id', 42);
        $user->exists = true;

        $this->expectException(RuntimeException::class);
        (new DelegatedCredentialIssuer())->issue($user, 'eduplugin');
    }

    public function test_it_rejects_a_user_model_that_is_not_persisted(): void
    {
        $user = new User();
        $user->setAttribute('id', 42);

        $this->expectException(RuntimeException::class);
        (new DelegatedCredentialIssuer())->issue($user, 'eduplugin');
    }

}
