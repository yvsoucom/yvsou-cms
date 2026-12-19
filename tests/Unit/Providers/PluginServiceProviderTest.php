<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Providers;

use Tests\\TestCase;

final class PluginServiceProviderTest extends TestCase
{
    public function test_core_provider_registries_do_not_register_a_plugin_service_provider(): void
    {
        $bootstrapProviders = file_get_contents(base_path('bootstrap/providers.php'));
        $legacyConfig = file_get_contents(config_path('app.php'));

        self::assertIsString($bootstrapProviders);
        self::assertIsString($legacyConfig);
        self::assertStringNotContainsString('PluginServiceProvider', $bootstrapProviders);
        self::assertStringNotContainsString('PluginServiceProvider', $legacyConfig);
    }

    public function test_core_api_route_file_does_not_import_plugin_route_files(): void
    {
        $apiRoutes = file_get_contents(base_path('routes/api_v1.php'));

        self::assertIsString($apiRoutes);
        self::assertStringContainsString('Plugin PHP routes are intentionally not loaded', $apiRoutes);
        self::assertDoesNotMatchRegularExpression('/(?:require|include)(_once)?\\s*\\(?[^;]*plugins\\//i', $apiRoutes);
    }
}
