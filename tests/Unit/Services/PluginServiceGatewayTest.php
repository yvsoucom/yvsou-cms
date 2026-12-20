<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginServiceGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    /** @var array<int, string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_gateway_posts_with_instance_mtls_and_explicit_delegation_token(): void
    {
        $tls = $this->tlsFiles();
        config()->set('plugins.instances.eduplugin', [
            'enabled' => true,
            'base_url' => 'https://edu.example.test',
            ...$tls,
        ]);

        Http::fake([
            'edu.example.test/api/v1/core/shortcodes/render' => Http::response(
                ['html' => '<p>Course list</p>'],
                200,
                ['Content-Type' => 'application/json'],
            ),
        ]);

        $result = app(PluginServiceGateway::class)->post(
            'eduplugin',
            'shortcodes/render',
            ['tag' => 'course-list', 'attributes' => []],
            'short-lived-plugin-audience-token',
        );

        self::assertSame(['html' => '<p>Course list</p>'], $result);
        Http::assertSent(fn ($request): bool =>
            $request->hasHeader('Authorization', 'Bearer short-lived-plugin-audience-token')
            && $request->url() === 'https://edu.example.test/api/v1/core/shortcodes/render'
        );
    }

    public function test_gateway_fails_closed_when_plugin_instance_is_not_enabled(): void
    {
        config()->set('plugins.instances.eduplugin', [
            'enabled' => false,
            'base_url' => 'https://edu.example.test',
        ]);

        $this->expectException(RuntimeException::class);

        app(PluginServiceGateway::class)->post(
            'eduplugin',
            'filters/apply',
            [],
            'short-lived-plugin-audience-token',
        );
    }

    public function test_gateway_rejects_missing_delegation_token_before_network_call(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);

        app(PluginServiceGateway::class)->post('eduplugin', 'filters/apply', [], '');
    }

    public function test_gateway_rejects_non_https_instance_url(): void
    {
        config()->set('plugins.instances.eduplugin', [
            'enabled' => true,
            'base_url' => 'http://edu.example.test',
        ]);

        $this->expectException(RuntimeException::class);

        app(PluginServiceGateway::class)->post(
            'eduplugin',
            'filters/apply',
            [],
            'short-lived-plugin-audience-token',
        );
    }

    public function test_gateway_fails_closed_when_mtls_material_is_missing(): void
    {
        config()->set('plugins.instances.eduplugin', [
            'enabled' => true,
            'base_url' => 'https://edu.example.test',
        ]);

        Http::fake();

        $this->expectException(RuntimeException::class);

        app(PluginServiceGateway::class)->post(
            'eduplugin',
            'filters/apply',
            [],
            'short-lived-plugin-audience-token',
        );
    }

    public function test_gateway_rejects_group_or_world_readable_client_private_key(): void
    {
        $tls = $this->tlsFiles();
        chmod($tls['client_key'], 0644);
        config()->set('plugins.instances.eduplugin', [
            'enabled' => true,
            'base_url' => 'https://edu.example.test',
            ...$tls,
        ]);

        $this->expectException(RuntimeException::class);

        app(PluginServiceGateway::class)->post(
            'eduplugin',
            'filters/apply',
            [],
            'short-lived-plugin-audience-token',
        );
    }

    /**
     * @return array{client_cert:string,client_key:string,ca_bundle:string}
     */
    private function tlsFiles(): array
    {
        $directory = sys_get_temp_dir() . '/yvsou-mtls-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);

        $files = [
            'client_cert' => $directory . '/client.crt',
            'client_key' => $directory . '/client.key',
            'ca_bundle' => $directory . '/ca.crt',
        ];

        foreach ($files as $path) {
            file_put_contents($path, 'test-only-placeholder');
            chmod($path, $path === $files['client_key'] ? 0600 : 0644);
            $this->temporaryFiles[] = $path;
        }

        return $files;
    }
}
