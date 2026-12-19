<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd., All rights reserved.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 */

use App\Services\DatabaseServerVersionService;
use App\Services\PluginCatalogService;
use App\Services\ShortcodeManager;
use App\Services\PluginShortcodeManager;

if (!function_exists('do_shortcode')) {
    function do_shortcode($content)
    {
        return app(ShortcodeManager::class)->render($content);
    }
}

if (!function_exists('do_plugin_shortcode')) {
    function do_plugin_shortcode($content)
    {
        return app(PluginShortcodeManager::class)->render($content);
    }
}

if (!function_exists('apply_plugin_filters')) {
    function apply_plugin_filters(string $pluginName, string $tag, $value, ...$args)
    {
        return app(\App\Services\PluginFilterManager::class)
            ->getManager($pluginName)
            ->applyFilters($tag, $value, ...$args);
    }
}

if (!function_exists('db_server_version')) {
    function db_server_version()
    {
        return app(DatabaseServerVersionService::class)->getVersion();
    }
}

if (!function_exists('get_all_plugins')) {
    function get_all_plugins(): array
    {
        return app(PluginCatalogService::class)->all();
    }
}
