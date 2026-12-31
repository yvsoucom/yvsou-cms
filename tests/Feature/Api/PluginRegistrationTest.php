<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\\Feature\\Api;

use App\\Services\\PluginRegistrationFileStore;
use App\\Services\\PluginRegistrationService;
use Illuminate\\Support\\Facades\\Cache;
use Tests\\TestCase;

final class PluginRegistrationTest extends TestCase
{
    private string $pluginSecret;
    private string $pluginPublic;
    private string $coreSecret;
    private string $storeDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        config(['plugins.auth_cache_store' => 'array']);
        Cache::store('array')->flush();
        $this->storeDirectory = sys_get_temp_dir() . '/yvsou-plugin-registry-' . bin2hex(random_bytes(8));
        $this->app->singleton(PluginRegistrationFileStore::class, fn () => new PluginRegistrationFileStore($this->storeDirectory));
        $plugin = sodium_crypto_sign_keypair();
        $this->pluginSecret = sodium_crypto_sign_secretkey($plugin);
        $this->pluginPublic = sodium_crypto_sign_publickey($plugin);
        $core = sodium_crypto_sign_keypair();
        $this->coreSecret = sodium_crypto_sign_secretkey($core);
        config(['plugins.core_signing_secret_key' => $this->encode($this->coreSecret)]);
    }

    protected function tearDown(): void
    {
        @unlink($this->storeDirectory . '/registry.json');
        @unlink($this->storeDirectory . '/.registry.lock');
        @rmdir($this->storeDirectory);
        parent::tearDown();
    }

    public function test_plugin_can_register_pending_and_core_returns_verifiable_signed_receipt(): void
    {
        $response = $this->postJson('/api/v1/plugins/registrations', $this->registrationInput($this->nonce()))
            ->assertAccepted()->assertJsonPath('success', true)
            ->assertJsonPath('registration.status', 'pending')
            ->assertJsonPath('registration.plugin_slug', 'eduplugin');
        $receipt = $response->json('registration');
        $corePublic = sodium_crypto_sign_publickey_from_secretkey($this->coreSecret);
        self::assertSame($this->encode($corePublic), $response->json('core_public_key'));
        self::assertTrue(sodium_crypto_sign_verify_detached(
            $this->decode($response->json('signature')),
            json_encode($receipt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $corePublic,
        ));
        $records = app(PluginRegistrationService::class)->all();
        self::assertCount(1, $records);
        self::assertSame('pending', $records[0]['status']);
        self::assertSame('remote', $records[0]['deployment_type']);
        self::assertFileExists($this->storeDirectory . '/registry.json');
        self::assertSame(0600, fileperms($this->storeDirectory . '/registry.json') & 0777);
    }

    public function test_registration_nonce_replay_is_rejected(): void
    {
        $input = $this->registrationInput($this->nonce());
        $this->postJson('/api/v1/plugins/registrations', $input)->assertAccepted();
        $this->postJson('/api/v1/plugins/registrations', $input)->assertUnprocessable();
        self::assertCount(1, app(PluginRegistrationService::class)->all());
    }

    public function test_invalid_plugin_signature_does_not_create_registration(): void
    {
        $input = $this->registrationInput($this->nonce());
        $input['signature'] = $this->encode(random_bytes(SODIUM_CRYPTO_SIGN_BYTES));
        $this->postJson('/api/v1/plugins/registrations', $input)->assertUnprocessable();
        self::assertCount(0, app(PluginRegistrationService::class)->all());
    }

    public function test_only_approved_registration_can_submit_signed_runtime_metadata(): void
    {
        $this->postJson('/api/v1/plugins/registrations', $this->registrationInput($this->nonce()))->assertAccepted();
        $record = app(PluginRegistrationService::class)->all()[0];
        app(PluginRegistrationService::class)->approve($record['id'], ['shortcodes.render']);
        $metadata = ['endpoint' => 'https://plugin.example.test/api', 'ip_address' => '203.0.113.20', 'version' => '1.2.3'];
        $nonce = $this->nonce();
        $timestamp = time();
        $transcript = json_encode([
            'protocol' => 'yvsou-plugin-runtime-metadata-v1', 'key_id' => $record['key_id'],
            'metadata' => $metadata, 'nonce' => $nonce, 'timestamp' => $timestamp,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($transcript, $this->pluginSecret);
        $this->postJson('/api/v1/plugins/runtime-metadata', [
            'key_id' => $record['key_id'], 'metadata' => $metadata, 'nonce' => $nonce,
            'timestamp' => $timestamp, 'signature' => $this->encode($signature),
        ])->assertOk()->assertJsonPath('registration.status', 'approved');
        $updated = app(PluginRegistrationService::class)->all()[0];
        self::assertSame('127.0.0.1', $updated['observed_ip']);
        self::assertSame($metadata['endpoint'], $updated['runtime_metadata']['endpoint']);
    }

    public function test_revoked_registration_returns_signed_revoked_state_and_cannot_be_reapproved(): void
    {
        $this->postJson('/api/v1/plugins/registrations', $this->registrationInput($this->nonce()))->assertAccepted();
        $service = app(PluginRegistrationService::class);
        $record = $service->all()[0];
        $service->approve($record['id'], ['shortcodes.render']);
        $revocation = $service->revoke($record['id']);
        self::assertSame('revoked', $revocation['registration']['status']);
        self::assertSame([], $revocation['registration']['approved_scopes']);
        $this->postJson('/api/v1/plugins/registrations', $this->registrationInput($this->nonce()))
            ->assertOk()->assertJsonPath('registration.status', 'revoked');
        $this->expectException(\\RuntimeException::class);
        $service->approve($record['id'], ['shortcodes.render']);
    }

    public function test_corrupt_registry_fails_closed_instead_of_overwriting_records(): void
    {
        if (!is_dir($this->storeDirectory)) mkdir($this->storeDirectory, 0700, true);
        file_put_contents($this->storeDirectory . '/registry.json', '{broken');
        $this->expectException(\\RuntimeException::class);
        app(PluginRegistrationFileStore::class)->synchronized(static fn (array &$data) => count($data['registrations']));
    }

    private function registrationInput(string $nonce): array
    {
        $timestamp = time();
        $public = $this->encode($this->pluginPublic);
        $transcript = json_encode([
            'protocol' => 'yvsou-plugin-registration-v1', 'plugin_slug' => 'eduplugin',
            'deployment_type' => 'remote', 'public_key' => $public, 'nonce' => $nonce, 'timestamp' => $timestamp,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return [
            'plugin_slug' => 'eduplugin', 'deployment_type' => 'remote', 'public_key' => $public,
            'nonce' => $nonce, 'timestamp' => $timestamp,
            'signature' => $this->encode(sodium_crypto_sign_detached($transcript, $this->pluginSecret)),
        ];
    }
    private function nonce(): string { return $this->encode(random_bytes(24)); }
    private function encode(string $value): string { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
    private function decode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }
}
