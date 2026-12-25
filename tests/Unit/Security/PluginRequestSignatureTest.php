<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\\Unit\\Security;

use App\\Security\\PluginRequestSignature;
use InvalidArgumentException;
use PHPUnit\\Framework\\TestCase;

final class PluginRequestSignatureTest extends TestCase
{
    public function test_ed25519_signature_verifies_for_canonical_plugin_request(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $publicKey = sodium_crypto_sign_publickey($pair);
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $message = PluginRequestSignature::message(
            'post',
            '/api/v1/plugin/callback?mode=render',
            '{"value":"hello"}',
            'instance-123',
            'key-1',
            1798190000,
            '0123456789abcdef',
            'https://core.example.test',
        );
        $rawSignature = sodium_crypto_sign_detached($message, $secretKey);
        $signature = rtrim(strtr(base64_encode($rawSignature), '+/', '-_'), '=');

        self::assertTrue(PluginRequestSignature::verify($message, $signature, $publicKey));
        self::assertFalse(PluginRequestSignature::verify($message . 'tampered', $signature, $publicKey));
        self::assertFalse(PluginRequestSignature::verify($message, $signature, str_repeat("\\0", 32)));

        sodium_memzero($secretKey);
        sodium_memzero($pair);
    }

    public function test_canonical_message_rejects_invalid_identity_and_request_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PluginRequestSignature::message(
            'POST',
            'api/v1/plugin/callback',
            '',
            'instance-123',
            'key-1',
            1798190000,
            '0123456789abcdef',
            'https://core.example.test',
        );
    }

    public function test_invalid_signature_encoding_fails_closed(): void
    {
        self::assertFalse(PluginRequestSignature::verify('message', 'not-a-signature', str_repeat("\\0", 32)));
    }
}
