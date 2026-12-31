<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Feature\Api;
use App\Services\PluginRegistrationFileStore;
use App\Services\PluginRegistrationService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class PluginRegistrationTest extends TestCase
{
    private string $pluginSecret;
    private string $pluginPublic;
    private string $coreSecret;
    private string $storeDirectory;
    protected function setUp(): void
    {
        parent::setUp();
        config(['plugins.auth_cache_store'=>'array']);
        Cache::store('array')->flush();
        $this->storeDirectory=sys_get_temp_dir().'/yvsou-plugin-registry-'.bin2hex(random_bytes(8));
        $this->app->singleton(PluginRegistrationFileStore::class,fn()=>new PluginRegistrationFileStore($this->storeDirectory));
        $plugin=sodium_crypto_sign_keypair(); $this->pluginSecret=sodium_crypto_sign_secretkey($plugin); $this->pluginPublic=sodium_crypto_sign_publickey($plugin);
        $core=sodium_crypto_sign_keypair(); $this->coreSecret=sodium_crypto_sign_secretkey($core);
        config(['plugins.core_signing_secret_key'=>$this->encode($this->coreSecret)]);
    }
    protected function tearDown(): void
    {
        @unlink($this->storeDirectory.'/registry.json'); @unlink($this->storeDirectory.'/.registry.lock'); @rmdir($this->storeDirectory);
        parent::tearDown();
    }
    public function test_registration_persists_private_file_and_returns_verifiable_core_receipt(): void
    {
        $response=$this->postJson('/api/v1/plugins/registrations',$this->registrationInput($this->nonce()))->assertAccepted()->assertJsonPath('registration.status','pending');
        $public=sodium_crypto_sign_publickey_from_secretkey($this->coreSecret);
        self::assertSame($this->encode($public),$response->json('core_public_key'));
        self::assertTrue(sodium_crypto_sign_verify_detached($this->decode($response->json('signature')),json_encode($response->json('registration'),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$public));
        self::assertCount(1,app(PluginRegistrationService::class)->all());
        self::assertFileExists($this->storeDirectory.'/registry.json');
        self::assertSame(0600,fileperms($this->storeDirectory.'/registry.json')&0777);
    }
    public function test_registration_nonce_replay_is_rejected(): void
    {
        $input=$this->registrationInput($this->nonce());
        $this->postJson('/api/v1/plugins/registrations',$input)->assertAccepted();
        $this->postJson('/api/v1/plugins/registrations',$input)->assertUnprocessable();
        self::assertCount(1,app(PluginRegistrationService::class)->all());
    }
    public function test_invalid_signature_does_not_create_registration(): void
    {
        $input=$this->registrationInput($this->nonce()); $input['signature']=$this->encode(random_bytes(SODIUM_CRYPTO_SIGN_BYTES));
        $this->postJson('/api/v1/plugins/registrations',$input)->assertUnprocessable();
        self::assertCount(0,app(PluginRegistrationService::class)->all());
    }
    public function test_approval_grants_are_scoped_to_exact_plugin_and_deployment_and_revoke_immediately(): void
    {
        $this->postJson('/api/v1/plugins/registrations', $this->registrationInput($this->nonce()))->assertAccepted();
        $service = app(PluginRegistrationService::class);

        self::assertNull($service->approvedScopesFor('eduplugin', 'remote'));
        $record = $service->all()[0];
        $service->approve($record['id'], ['shortcodes.render', 'filters.apply']);
        self::assertSame(['shortcodes.render', 'filters.apply'], $service->approvedScopesFor('eduplugin', 'remote'));
        self::assertNull($service->approvedScopesFor('eduplugin', 'local'));
        self::assertNull($service->approvedScopesFor('moneyplugin', 'remote'));

        $service->revoke($record['id']);
        self::assertNull($service->approvedScopesFor('eduplugin', 'remote'));
    }

    public function test_only_approved_identity_can_update_signed_runtime_metadata(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput($this->nonce()))->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0]; $service->approve($record['id'],['shortcodes.render']);
        $metadata=['endpoint'=>'https://plugin.example.test/api','ip_address'=>'203.0.113.20','version'=>'1.2.3'];
        $nonce=$this->nonce(); $timestamp=time();
        $transcript=json_encode(['protocol'=>'yvsou-plugin-runtime-metadata-v1','key_id'=>$record['key_id'],'metadata'=>$metadata,'nonce'=>$nonce,'timestamp'=>$timestamp],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $signature=sodium_crypto_sign_detached($transcript,$this->pluginSecret);
        $this->postJson('/api/v1/plugins/runtime-metadata',['key_id'=>$record['key_id'],'metadata'=>$metadata,'nonce'=>$nonce,'timestamp'=>$timestamp,'signature'=>$this->encode($signature)])->assertOk();
        $updated=$service->all()[0]; self::assertSame('127.0.0.1',$updated['observed_ip']); self::assertSame($metadata['endpoint'],$updated['runtime_metadata']['endpoint']);
    }
    public function test_revoked_identity_cannot_be_reapproved(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput($this->nonce()))->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0]; $service->approve($record['id'],['shortcodes.render']);
        $revoked=$service->revoke($record['id']); self::assertSame('revoked',$revoked['registration']['status']); self::assertSame([],$revoked['registration']['approved_scopes']);
        $again=$service->requestRegistration($this->registrationInput($this->nonce())); self::assertSame('revoked',$again['registration']['status']);
        $this->expectException(\RuntimeException::class); $service->approve($record['id'],['shortcodes.render']);
    }

    public function test_short_lived_bearer_is_bound_to_identity_and_invalidated_by_disable(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['posts.read']); $identity=$service->enable($record['id']);
        $identity= $service->enabledIdentity($record['id'],$record['key_id']);
        $credential=app(PluginCredentialService::class)->issue($identity,60);
        self::assertNotNull(app(PluginCredentialService::class)->resolve($credential['access_token']));
        $service->disable($record['id']);
        self::assertNull(app(PluginCredentialService::class)->resolve($credential['access_token']));
    }

    public function test_signed_request_signature_binds_method_path_body_identity_and_audience(): void
    {
        $message=PluginRequestSignature::message('POST','/api/v1/plugins/credentials','{}','123e4567-e89b-12d3-a456-426614174000',str_repeat('a',32),time(),$this->nonce(),config('app.url'));
        $signature=$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret));
        self::assertTrue(PluginRequestSignature::verify($message,$signature,$this->pluginPublic));
        self::assertFalse(PluginRequestSignature::verify($message.'x',$signature,$this->pluginPublic));
    }

    public function test_corrupt_registry_fails_closed(): void
    {
        mkdir($this->storeDirectory,0700,true); file_put_contents($this->storeDirectory.'/registry.json','{broken');
        $this->expectException(\RuntimeException::class);
        app(PluginRegistrationFileStore::class)->synchronized(static fn(array &$data)=>count($data['registrations']));
    }
    private function registrationInput(string $nonce): array
    {
        $timestamp=time(); $public=$this->encode($this->pluginPublic);
        $transcript=json_encode(['protocol'=>'yvsou-plugin-registration-v1','plugin_slug'=>'eduplugin','deployment_type'=>'remote','public_key'=>$public,'nonce'=>$nonce,'timestamp'=>$timestamp],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        return ['plugin_slug'=>'eduplugin','deployment_type'=>'remote','public_key'=>$public,'nonce'=>$nonce,'timestamp'=>$timestamp,'signature'=>$this->encode(sodium_crypto_sign_detached($transcript,$this->pluginSecret))];
    }
    private function nonce(): string { return $this->encode(random_bytes(24)); }
    private function encode(string $v): string { return rtrim(strtr(base64_encode($v),'+/','-_'),'='); }
    private function decode(string $v): string { return base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true); }
}
