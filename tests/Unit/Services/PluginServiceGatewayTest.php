<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace Tests\Unit\Services;

use App\Security\PluginRequestNonceStore;
use App\Services\PluginRegistrationFileStore;
use App\Services\PluginRegistrationService;
use App\Services\PluginServiceGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/yvsou-plugin-gateway-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/registry.json');
        @unlink($this->directory . '/.registry.lock');
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function test_gateway_uses_only_enabled_registration_endpoint_and_scope(): void
    {
        $gateway = new PluginServiceGateway($this->registrations([[
            'id' => '123e4567-e89b-12d3-a456-426614174000',
            'key_id' => str_repeat('a', 32),
            'public_key' => 'unused-in-gateway-test',
            'status' => 'enabled',
            'approved_scopes' => ['shortcodes.render'],
            'runtime_metadata' => ['namespace' => 'eduplugin', 'endpoint' => 'https://edu.example.test'],
        ]]));
        config(['remote_api.allowed_hosts' => ['edu.example.test']]);
        Http::fake(['edu.example.test/*' => Http::response(['html' => '<p>ok</p>'], 200, ['Content-Type' => 'application/json'])]);

        $result = $gateway->post('eduplugin', 'shortcodes/render', ['tag' => 'course-list'], 'delegation');

        self::assertSame('<p>ok</p>', $result['html']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer delegation'));
    }

    public function test_gateway_rejects_unregistered_disabled_or_unapproved_plugin_before_network_call(): void
    {
        $gateway = new PluginServiceGateway($this->registrations([]));
        Http::fake();
        try {
            $gateway->post('eduplugin', 'shortcodes/render', [], 'token');
            self::fail('Expected rejection');
        } catch (RuntimeException $exception) {
            self::assertSame('Plugin is not registered, enabled, scoped, or has no valid endpoint.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_gateway_rejects_unapproved_host_before_network_call(): void
    {
        $gateway = new PluginServiceGateway($this->registrations([[
            'id' => '123e4567-e89b-12d3-a456-426614174000',
            'key_id' => str_repeat('a', 32),
            'public_key' => 'unused-in-gateway-test',
            'status' => 'enabled',
            'approved_scopes' => ['shortcodes.render'],
            'runtime_metadata' => ['namespace' => 'eduplugin', 'endpoint' => 'https://attacker.example.test'],
        ]]));
        config(['remote_api.allowed_hosts' => ['edu.example.test']]);
        Http::fake();
        try {
            $gateway->post('eduplugin', 'shortcodes/render', [], 'token');
            self::fail('Expected rejection');
        } catch (RuntimeException $exception) {
            self::assertSame('Plugin is not registered, enabled, scoped, or has no valid endpoint.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    private function registrations(array $records): PluginRegistrationService
    {
        file_put_contents($this->directory . '/registry.json', json_encode([
            'version' => 2,
            'registrations' => $records,
        ], JSON_THROW_ON_ERROR));
        chmod($this->directory . '/registry.json', 0600);

        return new PluginRegistrationService(
            new PluginRequestNonceStore(),
            new PluginRegistrationFileStore($this->directory),
        );
    }
}
