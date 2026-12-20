<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services;

use App\\Services\\PluginServiceGateway;
use Illuminate\\Support\\Facades\\Http;
use RuntimeException;
use Tests\\TestCase;

final class PluginServiceGatewayTest extends TestCase
{
    public function test_gateway_posts_to_core_registered_instance_with_explicit_delegation_token(): void
    {
        config()->set('plugins.instances.eduplugin', [
            'enabled' => true,
            'base_url' => 'https://edu.example.test',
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
            'shortcodes/render',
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
}
