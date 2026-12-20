<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Services\Plugins\Supervisor\PluginCredentialDeliveryService;
use App\Services\Plugins\Supervisor\PluginCredentialEnvelopeService;
use App\Services\Plugins\Supervisor\PluginSupervisorClient;
use App\Services\Plugins\Supervisor\SupervisorCredentialEnvelope;
use App\Services\Plugins\Supervisor\SupervisorCredentialKeyStore;
use App\Services\Plugins\Supervisor\SupervisorOutcome;
use App\Services\Plugins\Supervisor\SupervisorRequest;
use App\Services\Plugins\Supervisor\SupervisorResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

final class PluginCredentialDeliveryServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $keyDirectory;
    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keyDirectory = sys_get_temp_dir() . '/yvsou-delivery-keys-' . bin2hex(random_bytes(8));
        mkdir($this->keyDirectory, 0700);
        $this->keyPath = $this->keyDirectory . '/credential-keys.json';

        $pair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($pair);
        $encoded = rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '=');
        file_put_contents($this->keyPath, json_encode(['credential-2026' => $encoded], JSON_THROW_ON_ERROR));
        chmod($this->keyPath, 0600);

        config([
            'plugin_supervisor.credential_keys_file' => $this->keyPath,
            'plugin_supervisor.trusted_owner_uid' => fileowner($this->keyDirectory),
            'plugin_supervisor.credential_key_id' => 'credential-2026',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        @rmdir($this->keyDirectory);
        parent::tearDown();
    }

    public function test_it_sends_only_a_pinned_hpke_envelope_and_never_marks_credentials_verified(): void
    {
        $plugin = 'EduPlugin';
        $secret = 'do-not-send-plaintext';
        DB::table('plugin_database_connections')->insert([
            'plugin_name' => $plugin,
            'driver' => 'mysql',
            'credential_version' => 5,
            'encrypted_config' => Crypt::encryptString(json_encode([
                'driver' => 'mysql',
                'host' => 'db.internal',
                'port' => 3306,
                'database' => 'edu',
                'username' => 'edu_runtime',
                'password' => $secret,
                'unix_socket' => '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => true,
                'engine' => null,
                'options' => [],
            ], JSON_THROW_ON_ERROR)),
            'requires_reconfirmation' => false,
            'verified_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => $plugin,
            'desired_state' => 'disabled',
            'observed_state' => 'unknown',
            'generation' => 9,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $client = Mockery::mock(PluginSupervisorClient::class);
        $client->shouldReceive('send')->once()->with(Mockery::on(
            static function (SupervisorRequest $request) use ($secret): bool {
                return $request->operation === 'deliver_database_credential'
                    && $request->credentialVersion === 5
                    && $request->requestId !== null
                    && $request->credentialKeyId === 'credential-2026'
                    && is_string($request->credentialEnc)
                    && is_string($request->credentialCiphertext)
                    && !str_contains($request->credentialCiphertext, $secret)
                    && !str_contains($request->credentialEnc, $secret);
            }
        ))->andReturn(SupervisorResult::unavailable());

        $envelopes = new PluginCredentialEnvelopeService(
            new SupervisorCredentialKeyStore(),
            new SupervisorCredentialEnvelope(),
        );
        $service = new PluginCredentialDeliveryService($envelopes, $client);

        $result = $service->deliver($plugin);

        self::assertSame(SupervisorOutcome::UNAVAILABLE, $result->outcome);
        self::assertNull(DB::table('plugin_database_connections')->where('plugin_name', $plugin)->value('verified_at'));
        self::assertSame(5, (int) DB::table('plugin_database_connections')->where('plugin_name', $plugin)->value('credential_version'));
        self::assertSame(5, (int) DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->value('credential_version'));
    }

    public function test_it_refuses_credentials_requiring_reconfirmation(): void
    {
        DB::table('plugin_database_connections')->insert([
            'plugin_name' => 'EduPlugin',
            'driver' => 'mysql',
            'credential_version' => 5,
            'encrypted_config' => Crypt::encryptString('{"driver":"mysql","password":"secret"}'),
            'requires_reconfirmation' => true,
            'verified_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $client = Mockery::mock(PluginSupervisorClient::class);
        $client->shouldNotReceive('send');
        $service = new PluginCredentialDeliveryService(
            new PluginCredentialEnvelopeService(new SupervisorCredentialKeyStore(), new SupervisorCredentialEnvelope()),
            $client,
        );

        self::assertSame(SupervisorOutcome::REJECTED, $service->deliver('EduPlugin')->outcome);
    }
}
