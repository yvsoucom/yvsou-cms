<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use App\Security\PluginRequestSignature;
use App\Services\PluginDelegationService;
use App\Services\PluginShortcodeManager;
use Illuminate\Support\Facades\Http;
use App\Services\PluginRegistrationFileStore;
use App\Services\PluginRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PluginDelegationIntrospectionTest extends TestCase
{
    use RefreshDatabase;

    private string $pluginSecret;
    private string $pluginPublic;
    private string $coreSecret;
    private string $registryDirectory;
    private string $nonceDirectory;
    private string $credentialDirectory;
    private string $registrationId;
    private string $keyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registryDirectory = sys_get_temp_dir() . '/yvsou-plugin-delegation-registry-' . bin2hex(random_bytes(8));
        $this->nonceDirectory = sys_get_temp_dir() . '/yvsou-plugin-delegation-nonces-' . bin2hex(random_bytes(8));
        $this->credentialDirectory = sys_get_temp_dir() . '/yvsou-plugin-delegation-credentials-' . bin2hex(random_bytes(8));
        config(['plugins.nonce_path' => $this->nonceDirectory, 'plugins.credential_path' => $this->credentialDirectory]);
        $this->app->singleton(PluginRegistrationFileStore::class, fn () => new PluginRegistrationFileStore($this->registryDirectory));

        $plugin = sodium_crypto_sign_keypair();
        $this->pluginSecret = sodium_crypto_sign_secretkey($plugin);
        $this->pluginPublic = sodium_crypto_sign_publickey($plugin);
        $core = sodium_crypto_sign_keypair();
        $this->coreSecret = sodium_crypto_sign_secretkey($core);
        config(['plugins.core_signing_secret_key' => $this->encode($this->coreSecret)]);

        $this->registrationId = $this->registerEnabledPlugin();
        $this->keyId = substr(hash('sha256', $this->pluginPublic), 0, 32);
    }

    protected function tearDown(): void
    {
        @unlink($this->registryDirectory . '/registry.json');
        @unlink($this->registryDirectory . '/.registry.lock');
        @rmdir($this->registryDirectory);
        @unlink($this->nonceDirectory . '/nonce-ledger.json');
        @unlink($this->nonceDirectory . '/.nonce-ledger.lock');
        @rmdir($this->nonceDirectory);
        @unlink($this->credentialDirectory . '/credential-ledger.json');
        @unlink($this->credentialDirectory . '/.credential-ledger.lock');
        @rmdir($this->credentialDirectory);
        parent::tearDown();
    }

    public function test_signed_registered_plugin_can_introspect_and_consume_one_time_user_delegation(): void
    {
        $user = $this->user();
        $token = app(PluginDelegationService::class)->issue($user, 'eduplugin', ['shortcodes.render'], 'shortcode:sdk-status');
        $response = $this->signedIntrospection($token, $this->nonce());

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('subject_id', $user->id)
            ->assertJsonPath('plugin', 'eduplugin')
            ->assertJsonPath('scopes.0', 'shortcodes.render')
            ->assertJsonPath('resource', 'shortcode:sdk-status');

        $ledger = file_get_contents($this->credentialDirectory . '/credential-ledger.json');
        self::assertIsString($ledger);
        self::assertStringNotContainsString(hash('sha256', $token), $ledger);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => hash('sha256', $token)]);

        $this->signedIntrospection($token, $this->nonce())->assertUnauthorized();
    }


    public function test_two_users_receive_distinct_resource_bound_delegations(): void
    {
        $firstUser = $this->user();
        $secondUser = $this->user();

        $firstToken = app(PluginDelegationService::class)->issue(
            $firstUser, 'eduplugin', ['shortcodes.render'], 'shortcode:course-list'
        );
        $secondToken = app(PluginDelegationService::class)->issue(
            $secondUser, 'eduplugin', ['shortcodes.render'], 'shortcode:course-list'
        );

        self::assertNotSame($firstToken, $secondToken);

        $firstResponse = $this->signedIntrospection($firstToken, $this->nonce());
        $secondResponse = $this->signedIntrospection($secondToken, $this->nonce());

        $firstResponse->assertOk()
            ->assertJsonPath('subject_id', $firstUser->id)
            ->assertJsonPath('resource', 'shortcode:course-list');
        $secondResponse->assertOk()
            ->assertJsonPath('subject_id', $secondUser->id)
            ->assertJsonPath('resource', 'shortcode:course-list');
    }

    public function test_disabled_plugin_cannot_introspect_delegation(): void
    {
        $user = $this->user();
        $token = app(PluginDelegationService::class)->issue($user, 'eduplugin', ['shortcodes.render'], 'shortcode:sdk-status');
        app(PluginRegistrationService::class)->disable($this->registrationId);

        $this->signedIntrospection($token, $this->nonce())->assertForbidden();
        $ledger = file_get_contents($this->credentialDirectory . '/credential-ledger.json');
        self::assertIsString($ledger);
        self::assertStringContainsString(hash('sha256', $token), $ledger);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => hash('sha256', $token)]);
    }

    public function test_core_page_shortcode_delegates_to_registered_process_and_sanitizes_html(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        config(['remote_api.allowed_hosts' => ['edu.example.test']]);
        Http::fake([
            'edu.example.test/api/v1/core/shortcodes/render' => Http::response(
                ['html' => '<strong>EduPlugin connected</strong><script>alert(1)</script>'],
                200,
                ['Content-Type' => 'application/json'],
            ),
        ]);

        $html = app(PluginShortcodeManager::class)->render('Before [eduplugin/sdk-status] After');

        self::assertStringContainsString('EduPlugin connected', $html);
        self::assertStringNotContainsString('<script>', $html);
        Http::assertSent(fn ($request): bool =>
            $request->url() === 'https://edu.example.test/api/v1/core/shortcodes/render'
            && $request->hasHeader('Authorization')
        );

        $ledger = json_decode((string) file_get_contents($this->credentialDirectory . '/credential-ledger.json'), true);
        self::assertSame([], $ledger['credentials'] ?? null);
    }

    public function test_plugin_signature_cannot_be_replayed(): void
    {
        $user = $this->user();
        $token = app(PluginDelegationService::class)->issue($user, 'eduplugin', ['shortcodes.render'], 'shortcode:sdk-status');
        $nonce = $this->nonce();
        $first = $this->signedIntrospection($token, $nonce);
        $first->assertOk();

        $this->signedIntrospection($token, $nonce)->assertStatus(409);
    }

    private function signedIntrospection(string $delegationToken, string $nonce)
    {
        $path = '/api/v1/plugins/eduplugin/introspect';
        $body = json_encode(['delegation_token' => $delegationToken], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = time();
        $message = PluginRequestSignature::message(
            'POST', $path, $body, $this->registrationId, $this->keyId,
            $timestamp, $nonce, rtrim((string) config('app.url'), '/')
        );
        $headers = [
            'X-Plugin-Registration-Id' => $this->registrationId,
            'X-Plugin-Key-Id' => $this->keyId,
            'X-Plugin-Timestamp' => (string) $timestamp,
            'X-Plugin-Nonce' => $nonce,
            'X-Plugin-Signature' => $this->encode(sodium_crypto_sign_detached($message, $this->pluginSecret)),
        ];

        $response = $this->withHeaders($headers)->postJson($path, ['delegation_token' => $delegationToken]);
        if ($response->status() === 401) {
            fwrite(STDERR, 'Delegation introspection returned 401: ' . json_encode($response->json()) . PHP_EOL);
        }
        return $response;
    }

    private function registerEnabledPlugin(): string
    {
        $details = [
            'display_name' => 'EduPlugin',
            'description' => 'Independent plugin',
            'version' => '1.0.0',
            'operator' => 'Tests',
            'deployment_type' => 'remote',
            'requested_scopes' => ['shortcodes.render'],
        ];
        $public = $this->encode($this->pluginPublic);
        $nonce = $this->nonce();
        $timestamp = time();
        $transcript = json_encode([
            'protocol' => 'yvsou-plugin-registration-v1',
            'details' => $details,
            'public_key' => $public,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $result = app(PluginRegistrationService::class)->requestRegistration($details + [
            'public_key' => $public,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
            'signature' => $this->encode(sodium_crypto_sign_detached($transcript, $this->pluginSecret)),
        ]);
        $id = $result['registration']['registration_id'];
        $service = app(PluginRegistrationService::class);
        $service->approve($id, ['shortcodes.render']);

        $metadata = ['namespace' => 'eduplugin', 'endpoint' => 'https://edu.example.test'];
        $metadataNonce = $this->nonce();
        $metadataTimestamp = time();
        $metadataTranscript = json_encode([
            'protocol' => 'yvsou-plugin-runtime-metadata-v1',
            'registration_id' => $id,
            'key_id' => substr(hash('sha256', $this->pluginPublic), 0, 32),
            'metadata' => $metadata,
            'nonce' => $metadataNonce,
            'timestamp' => $metadataTimestamp,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $service->updateRuntimeMetadata(
            substr(hash('sha256', $this->pluginPublic), 0, 32),
            $metadata,
            $this->encode(sodium_crypto_sign_detached($metadataTranscript, $this->pluginSecret)),
            $metadataNonce,
            $metadataTimestamp,
            '127.0.0.1'
        );
        $service->enable($id);
        return $id;
    }

    private function user(): User
    {
        return User::query()->create([
            'name' => 'plugin-test-' . bin2hex(random_bytes(4)),
            'alias_name' => 'plugin-test-' . bin2hex(random_bytes(4)),
            'email' => 'plugin-test-' . bin2hex(random_bytes(4)) . '@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }

    private function nonce(): string { return $this->encode(random_bytes(24)); }
    private function encode(string $value): string { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
}
