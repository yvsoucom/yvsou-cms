<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Feature\Api;
use App\Security\PluginRequestSignature;
use App\Services\PluginCredentialService;
use App\Services\PluginRegistrationFileStore;
use App\Services\PluginRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PluginRegistrationTest extends TestCase
{
    use RefreshDatabase;
    private string $pluginSecret;
    private string $pluginPublic;
    private string $coreSecret;
    private string $storeDirectory;
    private string $nonceDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $nonceDirectory=sys_get_temp_dir().'/yvsou-plugin-nonces-'.bin2hex(random_bytes(8));
        config(['plugins.nonce_path'=>$nonceDirectory]);
        $this->nonceDirectory=$nonceDirectory;
        $this->storeDirectory=sys_get_temp_dir().'/yvsou-plugin-registry-'.bin2hex(random_bytes(8));
        $this->app->singleton(PluginRegistrationFileStore::class,fn()=>new PluginRegistrationFileStore($this->storeDirectory));
        $plugin=sodium_crypto_sign_keypair();
        $this->pluginSecret=sodium_crypto_sign_secretkey($plugin);
        $this->pluginPublic=sodium_crypto_sign_publickey($plugin);
        $core=sodium_crypto_sign_keypair();
        $this->coreSecret=sodium_crypto_sign_secretkey($core);
        config(['plugins.core_signing_secret_key'=>$this->encode($this->coreSecret)]);
    }
    protected function tearDown(): void
    {
        @unlink($this->storeDirectory.'/registry.json');
        @unlink($this->storeDirectory.'/.registry.lock');
        @rmdir($this->storeDirectory);
        @unlink($this->nonceDirectory.'/nonce-ledger.json');
        @unlink($this->nonceDirectory.'/.nonce-ledger.lock');
        @rmdir($this->nonceDirectory);
        parent::tearDown();
    }
    public function test_registration_creates_pending_identity_without_slug_and_returns_signed_receipt(): void
    {
        $response=$this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted()->assertJsonPath('registration.status','pending');
        self::assertNotEmpty($response->json('registration.registration_id'));
        self::assertArrayNotHasKey('plugin_slug',$response->json('registration'));
        $public=sodium_crypto_sign_publickey_from_secretkey($this->coreSecret);
        self::assertTrue(sodium_crypto_sign_verify_detached($this->decode($response->json('signature')),json_encode($response->json('registration'),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$public));
        self::assertCount(1,app(PluginRegistrationService::class)->all());
        self::assertSame(0600,fileperms($this->storeDirectory.'/registry.json')&0777);
    }
    public function test_registration_nonce_replay_is_rejected(): void
    {
        $input=$this->registrationInput();
        $this->postJson('/api/v1/plugins/registrations',$input)->assertAccepted();
        $this->postJson('/api/v1/plugins/registrations',$input)->assertUnprocessable();
        self::assertCount(1,app(PluginRegistrationService::class)->all());
    }
    public function test_invalid_signature_does_not_create_registration(): void
    {
        $input=$this->registrationInput(); $input['signature']=$this->encode(random_bytes(SODIUM_CRYPTO_SIGN_BYTES));
        $this->postJson('/api/v1/plugins/registrations',$input)->assertUnprocessable();
        self::assertCount(0,app(PluginRegistrationService::class)->all());
    }
    public function test_approval_completes_registration_but_does_not_enable_access(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $approved=$service->approve($record['id'],['posts.read','shortcodes.render']);
        self::assertSame('registered',$approved['registration']['status']);
        self::assertNull($service->enabledIdentity($record['id'],$record['key_id']));
        self::assertSame(['posts.read','shortcodes.render'],$approved['registration']['approved_scopes']);
    }
    public function test_enable_disable_and_reenable_control_access_and_preserve_scopes(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['posts.read']); $service->enable($record['id']);
        self::assertSame(['posts.read'],$service->enabledIdentity($record['id'],$record['key_id'])['scopes']);
        $service->disable($record['id']);
        self::assertNull($service->enabledIdentity($record['id'],$record['key_id']));
        self::assertSame(['posts.read'],$service->all()[0]['approved_scopes']);
        $service->enable($record['id']);
        self::assertNotNull($service->enabledIdentity($record['id'],$record['key_id']));
    }
    public function test_signed_poll_returns_current_approval_decision(): void
    {
        $created=$this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $id=$created->json('registration.registration_id'); $keyId=substr(hash('sha256',$this->pluginPublic),0,32);
        $nonce=$this->nonce(); $timestamp=time();
        $message=json_encode(['protocol'=>'yvsou-plugin-registration-poll-v1','registration_id'=>$id,'key_id'=>$keyId,'nonce'=>$nonce,'timestamp'=>$timestamp],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $signature=$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret));
        app(PluginRegistrationService::class)->approve($id,['posts.read']);
        $this->getJson('/api/v1/plugins/registrations/'.$id.'/status?'.http_build_query(['key_id'=>$keyId,'nonce'=>$nonce,'timestamp'=>$timestamp,'signature'=>$signature]))
            ->assertOk()->assertJsonPath('registration.status','registered');
    }
    public function test_revocation_is_terminal_and_invalidates_identity(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['posts.read']); $service->enable($record['id']);
        $revoked=$service->revoke($record['id']);
        self::assertSame('revoked',$revoked['registration']['status']);
        self::assertSame([],$revoked['registration']['approved_scopes']);
        self::assertNull($service->enabledIdentity($record['id'],$record['key_id']));
        $this->expectException(\RuntimeException::class); $service->enable($record['id']);
    }
    public function test_signed_metadata_is_accepted_for_registered_identity(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0]; $service->approve($record['id'],['posts.read']);
        $metadata=['namespace'=>'eduplugin','endpoint'=>'https://plugin.example.test/api','ip_address'=>'203.0.113.20','version'=>'1.2.3'];
        $nonce=$this->nonce(); $timestamp=time();
        $message=json_encode(['protocol'=>'yvsou-plugin-runtime-metadata-v1','registration_id'=>$record['id'],'key_id'=>$record['key_id'],'metadata'=>$metadata,'nonce'=>$nonce,'timestamp'=>$timestamp],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $signature=sodium_crypto_sign_detached($message,$this->pluginSecret);
        $this->postJson('/api/v1/plugins/runtime-metadata',['key_id'=>$record['key_id'],'metadata'=>$metadata,'nonce'=>$nonce,'timestamp'=>$timestamp,'signature'=>$this->encode($signature)])->assertOk();
        self::assertSame('127.0.0.1',$service->all()[0]['observed_ip']);
    }
    public function test_short_lived_bearer_is_invalidated_immediately_when_disabled(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['posts.read']); $service->enable($record['id']);
        $credential=app(PluginCredentialService::class)->issue($service->enabledIdentity($record['id'],$record['key_id']),60);
        self::assertNotNull(app(PluginCredentialService::class)->resolve($credential['access_token']));
        $service->disable($record['id']);
        self::assertNull(app(PluginCredentialService::class)->resolve($credential['access_token']));
    }

    public function test_plugin_bearer_accesses_only_explicitly_scoped_core_route_and_disable_blocks_it(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['identity.read']); $service->enable($record['id']);
        $identity=$service->enabledIdentity($record['id'],$record['key_id']);
        $credential=app(PluginCredentialService::class)->issue($identity,60);
        $timestamp=time(); $nonce=$this->nonce(); $path='/api/v1/plugins/core/identity';
        $message=PluginRequestSignature::message('GET',$path,'',$record['id'],$record['key_id'],$timestamp,$nonce,rtrim((string)config('app.url'),'/'));
        $signature=$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret));
        $headers=['Authorization'=>'Bearer '.$credential['access_token'],'X-Plugin-Registration-Id'=>$record['id'],'X-Plugin-Key-Id'=>$record['key_id'],'X-Plugin-Timestamp'=>(string)$timestamp,'X-Plugin-Nonce'=>$nonce,'X-Plugin-Signature'=>$signature];
        $response=$this->withHeaders($headers)->get($path);
        self::assertSame(200,$response->status(),$response->getContent());
        $response->assertJsonPath('registration_id',$record['id']);
        $service->disable($record['id']);
        $this->getJson($path,$headers)->assertForbidden();
    }

    public function test_replay_is_rejected_and_disable_reenable_requires_a_fresh_bearer(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['identity.read']); $service->enable($record['id']);
        $identity=$service->enabledIdentity($record['id'],$record['key_id']);
        $credentials=app(PluginCredentialService::class);
        $oldCredential=$credentials->issue($identity,60);
        $path='/api/v1/plugins/core/identity'; $timestamp=time(); $nonce=$this->nonce();
        $message=PluginRequestSignature::message('GET',$path,'',$record['id'],$record['key_id'],$timestamp,$nonce,rtrim((string)config('app.url'),'/'));
        $signature=$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret));
        $headers=['Authorization'=>'Bearer '.$oldCredential['access_token'],'X-Plugin-Registration-Id'=>$record['id'],'X-Plugin-Key-Id'=>$record['key_id'],'X-Plugin-Timestamp'=>(string)$timestamp,'X-Plugin-Nonce'=>$nonce,'X-Plugin-Signature'=>$signature];
        $this->withHeaders($headers)->get($path)->assertOk();
        $this->withHeaders($headers)->get($path)->assertStatus(409);

        $service->disable($record['id']);
        self::assertNull($credentials->resolve($oldCredential['access_token']));
        $service->enable($record['id']);
        self::assertNull($credentials->resolve($oldCredential['access_token']));
        $fresh=$credentials->issue($service->enabledIdentity($record['id'],$record['key_id']),60);
        self::assertNotNull($credentials->resolve($fresh['access_token']));
    }

    public function test_revocation_invalidates_existing_bearer_and_prevents_reenable(): void
    {
        $this->postJson('/api/v1/plugins/registrations',$this->registrationInput())->assertAccepted();
        $service=app(PluginRegistrationService::class); $record=$service->all()[0];
        $service->approve($record['id'],['identity.read']); $service->enable($record['id']);
        $credentials=app(PluginCredentialService::class);
        $credential=$credentials->issue($service->enabledIdentity($record['id'],$record['key_id']),60);
        $service->revoke($record['id']);
        self::assertNull($credentials->resolve($credential['access_token']));
        $this->expectException(\RuntimeException::class);
        $service->enable($record['id']);
    }

    public function test_request_signature_binds_method_path_body_identity_and_audience(): void
    {
        $message=PluginRequestSignature::message('POST','/api/v1/plugins/credentials','{}','123e4567-e89b-12d3-a456-426614174000',str_repeat('a',32),time(),$this->nonce(),config('app.url'));
        $signature=$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret));
        self::assertTrue(PluginRequestSignature::verify($message,$signature,$this->pluginPublic));
        self::assertFalse(PluginRequestSignature::verify($message.'x',$signature,$this->pluginPublic));
    }

    public function test_legacy_approved_registry_migrates_to_registered_but_disabled_uuid_identity(): void
    {
        mkdir($this->storeDirectory,0700,true);
        file_put_contents($this->storeDirectory.'/registry.json',json_encode([
            'version'=>1,'next_id'=>2,'registrations'=>[[
                'id'=>1,'plugin_slug'=>'old-plugin','key_id'=>substr(hash('sha256',$this->pluginPublic),0,32),
                'public_key'=>$this->encode($this->pluginPublic),'deployment_type'=>'remote','status'=>'approved',
                'approved_scopes'=>['posts.read'],'runtime_metadata'=>null,'observed_ip'=>null,
                'approved_at'=>now()->toISOString(),'revoked_at'=>null,'last_seen_at'=>null,
                'created_at'=>now()->toISOString(),'updated_at'=>now()->toISOString()
            ]]
        ],JSON_THROW_ON_ERROR));
        $service=app(PluginRegistrationService::class);
        $record=$service->all()[0];
        self::assertSame('registered',$record['status']);
        self::assertSame(['posts.read'],$record['approved_scopes']);
        self::assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/',$record['id']);
        self::assertArrayNotHasKey('plugin_slug',$record);
        self::assertSame(2,json_decode(file_get_contents($this->storeDirectory.'/registry.json'),true)['version']);
        self::assertNull($service->enabledIdentity($record['id'],$record['key_id']));
    }

    public function test_corrupt_registry_fails_closed(): void
    {
        mkdir($this->storeDirectory,0700,true); file_put_contents($this->storeDirectory.'/registry.json','{broken');
        $this->expectException(\RuntimeException::class);
        app(PluginRegistrationFileStore::class)->synchronized(static fn(array &$data)=>count($data['registrations']));
    }
    private function registrationInput(): array
    {
        $details=['display_name'=>'Education Plugin','description'=>'Example independent plugin','version'=>'1.2.3','operator'=>'Example operator','deployment_type'=>'remote','requested_scopes'=>['posts.read','shortcodes.render','identity.read']];
        $public=$this->encode($this->pluginPublic); $nonce=$this->nonce(); $timestamp=time();
        $message=json_encode(['protocol'=>'yvsou-plugin-registration-v1','details'=>$details,'public_key'=>$public,'nonce'=>$nonce,'timestamp'=>$timestamp],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        return $details+['public_key'=>$public,'nonce'=>$nonce,'timestamp'=>$timestamp,'signature'=>$this->encode(sodium_crypto_sign_detached($message,$this->pluginSecret))];
    }
    private function nonce(): string { return $this->encode(random_bytes(24)); }
    private function encode(string $v): string { return rtrim(strtr(base64_encode($v),'+/','-_'),'='); }
    private function decode(string $v): string { return base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true); }
}
