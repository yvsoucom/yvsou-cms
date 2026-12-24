<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginInstanceCredentialService;
use App\Services\PluginInstanceRegistry;
use App\Services\PluginServiceGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_gateway_calls_exact_healthy_instance_using_rest_and_separate_credentials(): void
    {
        $credentials = app(PluginInstanceCredentialService::class);
        $secret = $credentials->register('eduplugin', 'instance-edu-0001', 'https://edu.example.test');
        $registry = app(PluginInstanceRegistry::class);
        $registry->recordHealth('eduplugin', 'instance-edu-0001', true, 12, null);
        $registry->setEnabled('eduplugin', 'instance-edu-0001', true);

        Http::fake(['edu.example.test/*' => Http::response(['html' => '<p>ok</p>'], 200, ['Content-Type' => 'application/json'])]);

        $result = app(PluginServiceGateway::class)->post(
            'eduplugin', 'shortcodes/render', ['tag' => 'course-list'],
            'user-delegation-token', 'instance-edu-0001'
        );

        self::assertSame('<p>ok</p>', $result['html']);
        Http::assertSent(fn ($request) =>
            $request->hasHeader('Authorization', 'Bearer user-delegation-token')
            && $request->hasHeader('X-Plugin-Instance-ID', 'instance-edu-0001')
            && $request->hasHeader('X-Plugin-Instance-Secret', $secret)
        );
    }

    public function test_gateway_fails_closed_for_disabled_or_unhealthy_instance(): void
    {
        app(PluginInstanceCredentialService::class)->register('eduplugin', 'instance-edu-0001', 'https://edu.example.test');
        Http::fake();

        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], 'delegation-token', 'instance-edu-0001');
        Http::assertNothingSent();
    }

    public function test_gateway_rejects_missing_delegation_token(): void
    {
        $this->expectException(RuntimeException::class);
        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], '', 'instance-edu-0001');
    }
}
