<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use JsonException;

final class PluginCatalogService
{
    /**
     * Return installed plugin metadata without executing plugin code.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $pluginPath = base_path('plugins');
        if (!is_dir($pluginPath) || is_link($pluginPath)) {
            return [];
        }

        $plugins = [];
        foreach (glob($pluginPath . DIRECTORY_SEPARATOR . '*/plugin.json') ?: [] as $manifestPath) {
            if (is_link(dirname($manifestPath)) || is_link($manifestPath) || !is_file($manifestPath)) {
                continue;
            }

            try {
                $metadata = json_decode(
                    (string) file_get_contents($manifestPath),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException) {
                continue;
            }

            if (!is_array($metadata)) {
                continue;
            }

            $directory = dirname($manifestPath);
            $slug = basename($directory);
            if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $slug) !== 1) {
                continue;
            }

            $plugins[] = [
                'slug' => $slug,
                'name' => $metadata['name'] ?? ['en' => $slug],
                'shortcodes' => is_array($metadata['shortcodes'] ?? null) ? $metadata['shortcodes'] : [],
                'menus' => is_array($metadata['menus'] ?? null) ? $metadata['menus'] : [],
                'enabled' => false,
                'legacy_enabled_flag' => is_file($directory . DIRECTORY_SEPARATOR . 'enabled.flag')
                    && !is_link($directory . DIRECTORY_SEPARATOR . 'enabled.flag'),
                'version' => $metadata['version'] ?? '1.0.0',
            ];
        }

        return $plugins;
    }
}
