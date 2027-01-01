<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
namespace App\Helpers;
use App\Services\PluginShortcodeManager;
use App\Services\ShortcodeManager;
function do_shortcodes(string $content, array $context = []): string
{
    $content = app(ShortcodeManager::class)->process($content, $context);
    return app(PluginShortcodeManager::class)->render($content, $context);
}
function add_shortcode(string $tag, callable $callback): void
{
    app(ShortcodeManager::class)->register($tag, $callback);
}
function do_plugin_shortcodes(string $pluginName, string $content, array $context = []): string
{
    return app(PluginShortcodeManager::class)->render($content, $context);
}
function add_plugin_shortcode(string $pluginName, string $tag, callable $callback): void
{
    throw new \LogicException('Plugin shortcode callbacks must be registered in the independent plugin service.');
}
