<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Unit\Services;
use App\Services\PluginHealthChecker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PluginHealthCheckerTest extends TestCase
{
    public function test_health_check_uses_configured_service_without_registry(): void
    {
        Cache::flush();
        config(['plugins.services.eduplugin'=>'https://edu.example.test','remote_api.allowed_hosts'=>['edu.example.test']]);
        Http::fake(['edu.example.test/*'=>Http::response(['status'=>'ok','plugin'=>'eduplugin'],200,['Content-Type'=>'application/json'])]);
        self::assertTrue(app(PluginHealthChecker::class)->check('eduplugin'));
    }

    public function test_unconfigured_or_wrong_host_is_unhealthy_without_network_call(): void
    {
        config(['plugins.services.eduplugin'=>'https://evil.example.test','remote_api.allowed_hosts'=>['edu.example.test']]);
        Http::fake();
        self::assertFalse(app(PluginHealthChecker::class)->check('eduplugin'));
        Http::assertNothingSent();
    }
}
