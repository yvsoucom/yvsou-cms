<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Feature\Api;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PluginDelegationIntrospectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_configured_plugin_can_consume_a_matching_user_delegation_once(): void
    {
        config(['plugins.credentials.eduplugin' => 'backend-secret']);
        $user = User::query()->create([
            'name'=>'plugin-test','alias_name'=>'plugin-test-'.uniqid(),
            'email'=>'plugin-test-'.uniqid().'@example.test','password'=>Hash::make('test-password'),'role'=>'user',
        ]);
        $token = app(ApiTokenService::class)->issueDelegation($user,'eduplugin',['shortcodes.render']);
        $headers=['Authorization'=>'Bearer backend-secret','X-User-Delegation'=>$token];

        $this->withHeaders($headers)->postJson('/api/v1/plugins/eduplugin/introspect')
            ->assertOk()->assertJsonPath('success',true)
            ->assertJsonPath('data.subject_id',$user->id)
            ->assertJsonPath('data.plugin','eduplugin')
            ->assertJsonPath('data.scopes.0','shortcodes.render')
            ->assertHeader('Cache-Control','no-store, private');

        $this->withHeaders($headers)->postJson('/api/v1/plugins/eduplugin/introspect')->assertUnauthorized();
    }

    public function test_unknown_plugin_or_wrong_backend_secret_does_not_consume_delegation(): void
    {
        config(['plugins.credentials.eduplugin'=>'backend-secret']);
        $user=User::query()->create([
            'name'=>'plugin-test','alias_name'=>'plugin-test-'.uniqid(),
            'email'=>'plugin-test-'.uniqid().'@example.test','password'=>Hash::make('test-password'),'role'=>'user',
        ]);
        $token=app(ApiTokenService::class)->issueDelegation($user,'eduplugin',['filters.apply']);
        $this->withHeaders(['Authorization'=>'Bearer wrong','X-User-Delegation'=>$token])
            ->postJson('/api/v1/plugins/eduplugin/introspect')->assertUnauthorized();
        $this->withHeaders(['Authorization'=>'Bearer backend-secret','X-User-Delegation'=>$token])
            ->postJson('/api/v1/plugins/moneyplugin/introspect')->assertUnauthorized();
        $this->assertDatabaseHas('api_tokens',['token_hash'=>hash('sha256',$token),'is_revoked'=>false]);
    }
}
