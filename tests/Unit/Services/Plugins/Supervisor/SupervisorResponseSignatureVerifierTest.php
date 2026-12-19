<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\SupervisorResponseSignatureVerifier;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class SupervisorResponseSignatureVerifierTest extends TestCase
{
    private ?string $keyFile = null;

    protected function tearDown(): void
    {
        if ($this->keyFile !== null) {
            File::delete($this->keyFile);
        }

        parent::tearDown();
    }

    public function test_valid_ed25519_signature_is_accepted_only_from_pinned_key_file(): void
    {
        if (!extension_loaded('sodium')) {
            self::markTestSkipped('The sodium extension is required.');
        }

        [$secretKey, $publicKey] = $this->writePinnedKey();
        $payload = '{"generation":4,"package_digest":"' . str_repeat('a', 64)
            . '","plugin_id":"SignedPlugin","protocol":1,"request_id":"123e4567-e89b-42d3-a456-426614174000",'
            . '"status":"ok","supervisor_instance_id":"runtime-1"}';
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($payload, $secretKey)), '+/', '-_'), '=');

        self::assertTrue(app(SupervisorResponseSignatureVerifier::class)->verify($payload, 'primary-2026', $signature));
        self::assertFalse(app(SupervisorResponseSignatureVerifier::class)->verify($payload, 'untrusted-key', $signature));
    }

    public function test_tampered_or_noncanonical_payload_is_rejected(): void
    {
        if (!extension_loaded('sodium')) {
            self::markTestSkipped('The sodium extension is required.');
        }

        [$secretKey] = $this->writePinnedKey();
        $payload = '{"plugin_id":"SignedPlugin","generation":4}';
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($payload, $secretKey)), '+/', '-_'), '=');
        $verifier = app(SupervisorResponseSignatureVerifier::class);

        self::assertFalse($verifier->verify('{"plugin_id":"OtherPlugin","generation":4}', 'primary-2026', $signature));
        self::assertFalse($verifier->verify('{"generation":4,"plugin_id":"SignedPlugin"}', 'primary-2026', $signature));
        self::assertFalse($verifier->verify('{"plugin_id":"SignedPlugin","plugin_id":"OtherPlugin","generation":4}', 'primary-2026', $signature));
    }

    public function test_invalid_signature_encoding_is_rejected(): void
    {
        if (!extension_loaded('sodium')) {
            self::markTestSkipped('The sodium extension is required.');
        }

        $this->writePinnedKey();

        self::assertFalse(
            app(SupervisorResponseSignatureVerifier::class)->verify(
                '{"generation":1}',
                'primary-2026',
                'invalid',
            )
        );
    }


    public function test_signed_response_must_match_the_exact_request_context(): void
    {
        if (!extension_loaded('sodium')) {
            self::markTestSkipped('The sodium extension is required.');
        }

        [$secretKey] = $this->writePinnedKey();
        $payload = '{"generation":4,"key_id":"primary-2026","observed_at":"2026-12-20T00:00:00Z",'
            . '"package_digest":"' . str_repeat('a', 64)
            . '","plugin_id":"SignedPlugin","protocol":1,'
            . '"request_id":"123e4567-e89b-42d3-a456-426614174000","status":"ok",'
            . '"supervisor_instance_id":"runtime-1"}';
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($payload, $secretKey)), '+/', '-_'), '=');
        $expected = [
            'protocol' => 1,
            'request_id' => '123e4567-e89b-42d3-a456-426614174000',
            'plugin_id' => 'SignedPlugin',
            'generation' => 4,
            'package_digest' => str_repeat('a', 64),
        ];
        $verifier = app(SupervisorResponseSignatureVerifier::class);

        self::assertTrue($verifier->verifyResponse($payload, 'primary-2026', $signature, $expected));
        $expected['generation'] = 3;
        self::assertFalse($verifier->verifyResponse($payload, 'primary-2026', $signature, $expected));
    }

    private function writePinnedKey(): array
    {
        $pair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $publicKey = sodium_crypto_sign_publickey($pair);
        $encoded = rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '=');

        $this->keyFile = tempnam(sys_get_temp_dir(), 'yvsou-supervisor-keys-');
        file_put_contents($this->keyFile, json_encode(['primary-2026' => $encoded], JSON_THROW_ON_ERROR));
        chmod($this->keyFile, 0600);
        config(['plugin_supervisor.signing_keys_file' => $this->keyFile]);

        return [$secretKey, $publicKey];
    }
}
