<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DatabaseServerVersionService;
use App\Services\PluginCatalogService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class HelperBusinessLogicServicesTest extends TestCase
{
    public function test_database_server_version_is_provided_by_service(): void
    {
        $version = app(DatabaseServerVersionService::class)->getVersion();

        self::assertIsString($version);
        self::assertNotSame('', $version);
    }

    public function test_plugin_catalog_reads_metadata_without_executing_plugin_php(): void
    {
        $plugin = 'CatalogServiceTest' . bin2hex(random_bytes(4));
        $directory = base_path('plugins/' . $plugin);
        $marker = storage_path('framework/testing/' . $plugin . '.executed');

        File::ensureDirectoryExists($directory);
        File::ensureDirectoryExists(dirname($marker));
        File::put($directory . '/plugin.json', json_encode([
            'name' => ['en' => 'Catalog test'],
            'version' => '1.2.3',
            'type' => 'plugin',
            'shortcodes' => ['hello'],
            'menus' => [],
        ], JSON_THROW_ON_ERROR));
        File::put($directory . '/enabled.flag', 'enabled');
        File::put($directory . '/execute.php', '<?php file_put_contents(' . var_export($marker, true) . ', "executed");');

        try {
            $plugins = app(PluginCatalogService::class)->all();
            $entry = collect($plugins)->firstWhere('slug', $plugin);

            self::assertIsArray($entry);
            self::assertSame('1.2.3', $entry['version']);
            self::assertFalse($entry['enabled'], 'A legacy filesystem marker must never authorize plugin execution.');
            self::assertTrue($entry['legacy_enabled_flag']);
            self::assertFileDoesNotExist($marker);
        } finally {
            File::deleteDirectory($directory);
            File::delete($marker);
        }
    }

    public function test_legacy_helpers_delegate_to_services(): void
    {
        self::assertSame(
            app(DatabaseServerVersionService::class)->getVersion(),
            db_server_version()
        );
        self::assertIsArray(get_all_plugins());
    }
}
