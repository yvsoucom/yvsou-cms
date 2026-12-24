<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
namespace app\Helpers;
use App\Services\FilterManager;
use App\Services\PluginFilterManager;
function apply_filters(string $tag, $value, ...$args)
{
    if (preg_match('/\A([a-z][a-z0-9_-]{1,63})\/([a-z][a-z0-9_-]{1,63})\z/', $tag, $m) === 1) {
        return app(PluginFilterManager::class)->apply($m[1], $m[2], $value, $args);
    }
    return app(FilterManager::class)->applyFilters($tag, $value, ...$args);
}
function add_filter(string $tag, callable $callback, int $priority = 10, $accepted_args = 1)
{
    app(FilterManager::class)->addFilter($tag, $callback, $priority, $accepted_args);
}
function apply_plugin_filters(string $pluginName, string $tag, $value, ...$args)
{
    return app(PluginFilterManager::class)->apply($pluginName, $tag, $value, $args);
}
function add_plugin_filter(string $pluginName, string $tag, callable $callback, int $priority = 10, int $accepted_args = 1)
{
    throw new \LogicException('Plugin filter callbacks must be registered in the independent plugin service.');
}
