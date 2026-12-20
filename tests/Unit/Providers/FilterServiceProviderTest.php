<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Providers;

use App\\Providers\\FilterServiceProvider;
use Illuminate\\Support\\Facades\\File;
use Tests\\TestCase;

final class FilterServiceProviderTest extends TestCase
{
    public function test_boot_does_not_include_enabled_plugin_filter_php_files(): void
    {
        $pluginRoot = base_path('plugins/__test_filter_fixture');
        File::ensureDirectoryExists($pluginRoot . '/Filters');
        File::put($pluginRoot . '/enabled.flag', 'enabled');
        File::put($pluginRoot . '/Filters/register.php', <<<'PHP'
<?php
app()->instance('plugin.filter.fixture.loaded', true);
PHP);

        try {
            $provider = new FilterServiceProvider($this->app);
            $provider->register();
            $provider->boot();

            self::assertFalse($this->app->bound('plugin.filter.fixture.loaded'));
        } finally {
            File::deleteDirectory($pluginRoot);
        }
    }
}
