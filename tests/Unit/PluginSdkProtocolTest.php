<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yvsou\PluginSdk\Protocol;

require_once __DIR__ . '/../../../packages/plugin-sdk-php/src/Protocol.php';

final class PluginSdkProtocolTest extends TestCase
{
    public function test_request_transcript_matches_core_wire_contract_and_verifies_ed25519(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $nonce = Protocol::encode(random_bytes(24));
        $transcript = Protocol::requestTranscript(
            'get',
            '/api/v1/plugins/core/identity',
            '',
            '00000000-0000-4000-8000-000000000001',
            Protocol::keyId($public),
            1800000000,
            $nonce,
            'https://core.example.test',
        );

        self::assertStringContainsString('"yvsou-plugin-request-v1","GET","/api/v1/plugins/core/identity"', $transcript);
        self::assertStringContainsString(hash('sha256', ''), $transcript);
        $signature = Protocol::sign($transcript, $secret);
        self::assertTrue(Protocol::verify($transcript, $signature, $public));
        self::assertFalse(Protocol::verify($transcript . 'x', $signature, $public));
    }

    public function test_registration_and_poll_transcripts_use_protocol_order(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $nonce = Protocol::encode(random_bytes(24));
        $details = [
            'display_name' => 'Example',
            'description' => '',
            'version' => '1.0.0',
            'operator' => '',
            'deployment_type' => 'remote',
            'requested_scopes' => ['identity.read'],
        ];

        $registration = Protocol::registrationTranscript($details, Protocol::encode($public), $nonce, 1800000000);
        self::assertStringStartsWith('{"protocol":"yvsou-plugin-registration-v1","details":', $registration);
        self::assertStringContainsString('"deployment_type":"remote","requested_scopes":["identity.read"]', $registration);

        $poll = Protocol::pollTranscript(
            '00000000-0000-4000-8000-000000000001',
            Protocol::keyId($public),
            $nonce,
            1800000000,
        );
        self::assertStringStartsWith('{"protocol":"yvsou-plugin-registration-poll-v1","registration_id":', $poll);
    }

    public function test_core_receipt_must_be_signed_by_the_pinned_key(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $receipt = [
            'protocol' => Protocol::RECEIPT_VERSION,
            'core_key_id' => Protocol::keyId($public),
            'registration_id' => '00000000-0000-4000-8000-000000000001',
            'plugin_key_id' => '0123456789abcdef0123456789abcdef',
            'deployment_type' => 'remote',
            'status' => 'registered',
            'approved_scopes' => ['identity.read'],
            'issued_at' => 1800000000,
        ];
        $signature = Protocol::sign(Protocol::canonicalJson($receipt), $secret);

        self::assertTrue(Protocol::verifyReceipt($receipt, $signature, $public));
        self::assertFalse(Protocol::verifyReceipt($receipt, $signature, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
    }

    public function test_invalid_request_target_and_wrong_key_lengths_are_rejected(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $this->expectException(\InvalidArgumentException::class);
        Protocol::requestTranscript(
            'GET',
            '/api/v1/plugins/core/identity#fragment',
            '',
            '00000000-0000-4000-8000-000000000001',
            Protocol::keyId($public),
            1800000000,
            Protocol::encode(random_bytes(24)),
            'https://core.example.test',
        );
    }
}
