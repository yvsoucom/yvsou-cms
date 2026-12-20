<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\PluginSupervisorClient;
use App\Services\Plugins\Supervisor\SupervisorOutcome;
use App\Services\Plugins\Supervisor\SupervisorRequest;
use App\Services\Plugins\Supervisor\SupervisorResult;
use App\Services\Plugins\Supervisor\UnavailablePluginSupervisorClient;
use InvalidArgumentException;
use Tests\TestCase;

final class PluginSupervisorClientTest extends TestCase
{
    public function test_core_binds_supervisor_client_to_fail_closed_implementation(): void
    {
        $client = app(PluginSupervisorClient::class);

        self::assertInstanceOf(UnavailablePluginSupervisorClient::class, $client);

        $request = SupervisorRequest::make(
            'inspect',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
        );

        $result = $client->send($request);

        self::assertSame(SupervisorOutcome::UNAVAILABLE, $result->outcome);
        self::assertFalse($result->succeeded());
        self::assertFalse($result->isRoutable());
    }


    public function test_only_verified_ok_status_is_success_and_never_directly_routable(): void
    {
        $success = SupervisorResult::fromVerifiedStatus('ok');
        self::assertTrue($success->succeeded());
        self::assertFalse($success->isRoutable());

        $notFound = SupervisorResult::fromVerifiedStatus('not_found');
        self::assertSame(SupervisorOutcome::REJECTED, $notFound->outcome);
        self::assertFalse($notFound->succeeded());
        self::assertFalse($notFound->isRoutable());

        $unavailable = SupervisorResult::fromVerifiedStatus('unavailable');
        self::assertSame(SupervisorOutcome::UNAVAILABLE, $unavailable->outcome);
    }

    public function test_request_rejects_unknown_operations_and_untrusted_identifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SupervisorRequest::make('exec', 'ExamplePlugin', 1, str_repeat('a', 64));
    }

    public function test_state_changing_request_requires_uuid_v4_idempotency_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SupervisorRequest::make(
            'stop',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
        );
    }

    public function test_provision_requires_manifest_digest_and_idempotency_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SupervisorRequest::make(
            'provision',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
            '123e4567-e89b-42d3-a456-426614174000',
        );
    }

    public function test_verify_requires_positive_credential_version_and_32_byte_challenge(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SupervisorRequest::make(
            'verify',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
            credentialVersion: 2,
            challenge: 'too-short',
        );
    }

    public function test_credential_delivery_request_accepts_only_a_complete_encrypted_envelope(): void
    {
        $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $ciphertext = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $request = SupervisorRequest::make(
            'deliver_database_credential',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
            '123e4567-e89b-42d3-a456-426614174000',
            credentialVersion: 2,
            credentialKeyId: 'credential-2026',
            credentialEnc: $key,
            credentialCiphertext: $ciphertext,
            requestId: '123e4567-e89b-42d3-a456-426614174001',
        );

        self::assertSame('deliver_database_credential', $request->operation);
        self::assertSame(2, $request->credentialVersion);
        self::assertSame($key, $request->credentialEnc);
        self::assertSame($ciphertext, $request->credentialCiphertext);
        self::assertSame('123e4567-e89b-42d3-a456-426614174001', $request->requestId);
    }

    public function test_credential_delivery_rejects_missing_or_plaintext_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SupervisorRequest::make(
            'deliver_database_credential',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
            '123e4567-e89b-42d3-a456-426614174000',
            credentialVersion: 2,
            credentialKeyId: 'credential-2026',
            credentialEnc: 'plaintext-password',
            credentialCiphertext: 'plaintext-password',
        );
    }

    public function test_valid_verify_request_is_accepted_by_contract(): void
    {
        $request = SupervisorRequest::make(
            'verify',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
            '123e4567-e89b-42d3-a456-426614174000',
            credentialVersion: 2,
            challenge: rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
        );

        self::assertSame('verify', $request->operation);
        self::assertSame(2, $request->credentialVersion);
    }
}
