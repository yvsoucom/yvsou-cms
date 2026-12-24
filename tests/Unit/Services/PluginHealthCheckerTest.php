<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginHealthChecker;
use App\Services\PluginInstanceCredentialService;
use App\Services\PluginInstanceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PluginHealthCheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_health_check_persists_healthy_status(): void
    {
        $credentials = app(PluginInstanceCredentialService::class);
        $secret = $credentials->register('eduplugin', 'edu-01', 'https://edu.example.test');
        Http::fake(['edu.example.test/*' => Http::response([
            'status' => 'ok', 'plugin' => 'eduplugin', 'instance_id' => 'edu-01',
        ], 200)]);

        self::assertTrue(app(PluginHealthChecker::class)->check('eduplugin', 'edu-01'));
        $instance = app(PluginInstanceRegistry::class)->find('eduplugin', 'edu-01');
        self::assertSame('healthy', $instance->health_status);
        Http::assertSent(fn ($request) => $request->hasHeader('X-Plugin-Instance-Secret', $secret));
    }

    public function test_wrong_instance_identity_is_unhealthy(): void
    {
        app(PluginInstanceCredentialService::class)->register('eduplugin', 'edu-01', 'https://edu.example.test');
        Http::fake(['*' => Http::response(['status' => 'ok', 'plugin' => 'eduplugin', 'instance_id' => 'other'], 200)]);

        self::assertFalse(app(PluginHealthChecker::class)->check('eduplugin', 'edu-01'));
        self::assertSame('unhealthy', app(PluginInstanceRegistry::class)->find('eduplugin', 'edu-01')->health_status);
    }
}
