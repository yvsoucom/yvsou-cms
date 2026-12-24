<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Unit\Services;
use App\Services\PluginServiceGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    public function test_gateway_calls_only_configured_https_service_with_user_delegation(): void
    {
        config(['plugins.services.eduplugin'=>'https://edu.example.test','remote_api.allowed_hosts'=>['edu.example.test']]);
        Http::fake(['edu.example.test/*'=>Http::response(['html'=>'<p>ok</p>'],200,['Content-Type'=>'application/json'])]);
        $result=app(PluginServiceGateway::class)->post('eduplugin','shortcodes/render',['tag'=>'course-list'],'delegation');
        self::assertSame('<p>ok</p>',$result['html']);
        Http::assertSent(fn($request)=>$request->hasHeader('Authorization','Bearer delegation'));
    }

    public function test_gateway_rejects_unconfigured_hosts_and_arbitrary_operations(): void
    {
        config(['plugins.services.eduplugin'=>'https://attacker.example.test','remote_api.allowed_hosts'=>['edu.example.test']]);
        Http::fake();
        try { app(PluginServiceGateway::class)->post('eduplugin','shortcodes/render',[],'token'); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Plugin service is not configured.',$e->getMessage()); }
        Http::assertNothingSent();
    }
}
