<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Unit\Services;

use App\Services\PluginRegistrationService;
use App\Services\PluginServiceGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    public function test_gateway_uses_only_enabled_registration_endpoint_and_scope(): void
    {
        $registrations = $this->createMock(PluginRegistrationService::class);
        $registrations->expects(self::once())->method('enabledService')
            ->with('eduplugin', 'shortcodes.render')
            ->willReturn([
                'registration_id' => '123e4567-e89b-12d3-a456-426614174000',
                'key_id' => str_repeat('a', 32),
                'namespace' => 'eduplugin',
                'endpoint' => 'https://edu.example.test',
                'scopes' => ['shortcodes.render'],
            ]);
        config(['remote_api.allowed_hosts' => ['edu.example.test']]);
        Http::fake(['edu.example.test/*' => Http::response(['html' => '<p>ok</p>'], 200, ['Content-Type' => 'application/json'])]);

        $result = (new PluginServiceGateway($registrations))->post(
            'eduplugin', 'shortcodes/render', ['tag' => 'course-list'], 'delegation'
        );

        self::assertSame('<p>ok</p>', $result['html']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer delegation'));
    }

    public function test_gateway_rejects_unregistered_disabled_or_unapproved_plugin_before_network_call(): void
    {
        $registrations = $this->createMock(PluginRegistrationService::class);
        $registrations->expects(self::once())->method('enabledService')->with('eduplugin', 'shortcodes.render')->willReturn(null);
        Http::fake();
        try {
            (new PluginServiceGateway($registrations))->post('eduplugin', 'shortcodes/render', [], 'token');
            self::fail('Expected rejection');
        } catch (RuntimeException $exception) {
            self::assertSame('Plugin is not registered, enabled, scoped, or has no valid endpoint.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_gateway_rejects_unapproved_host_before_network_call(): void
    {
        $registrations = $this->createMock(PluginRegistrationService::class);
        $registrations->method('enabledService')->willReturn([
            'endpoint' => 'https://attacker.example.test',
            'namespace' => 'eduplugin',
            'scopes' => ['shortcodes.render'],
        ]);
        config(['remote_api.allowed_hosts' => ['edu.example.test']]);
        Http::fake();
        try {
            (new PluginServiceGateway($registrations))->post('eduplugin', 'shortcodes/render', [], 'token');
            self::fail('Expected rejection');
        } catch (RuntimeException $exception) {
            self::assertSame('Plugin is not registered, enabled, scoped, or has no valid endpoint.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }
}
