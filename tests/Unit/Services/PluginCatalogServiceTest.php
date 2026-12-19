<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginCatalogService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PluginCatalogServiceTest extends TestCase
{
    public function test_legacy_enabled_marker_is_never_reported_as_runtime_activation(): void
    {
        $plugin = 'CatalogLegacyFlagTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ], JSON_THROW_ON_ERROR));
        File::put($directory . '/enabled.flag', '');

        try {
            $record = collect(app(PluginCatalogService::class)->all())
                ->firstWhere('slug', $plugin);

            self::assertIsArray($record);
            self::assertFalse($record['enabled']);
            self::assertTrue($record['legacy_enabled_flag']);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
