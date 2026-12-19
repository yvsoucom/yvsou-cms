<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Services\\Plugins;

use PHPUnit\\Framework\\TestCase;

final class PluginAutoloadIsolationTest extends TestCase
{
    public function test_composer_does_not_autoload_plugin_php_into_the_core_process(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(base_path('composer.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $psr4 = $manifest['autoload']['psr-4'] ?? [];

        self::assertArrayNotHasKey(
            'Plugins\\\\',
            $psr4,
            'Third-party plugin namespaces must never be autoloaded by the Core Composer loader.'
        );

        foreach ($psr4 as $directory) {
            self::assertNotSame(
                'plugins/',
                $directory,
                'The Core Composer loader must not map any namespace to the plugin directory.'
            );
        }
    }
}
