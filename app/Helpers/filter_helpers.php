<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2025-08-13
*
* SPDX-License-Identifier: GPL-3.0-or-later
* License: Dual Licensed – GPLv3 or Commercial
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* As an alternative to GPLv3, commercial licensing is available for organizations
* or individuals requiring proprietary usage, private modifications, or support.
*
* Contact: yvsoucom@gmail.com
* GPL License: https://www.gnu.org/licenses/gpl-3.0.html
*/
 
namespace app\Helpers ;

use App\Services\FilterManager;
use App\Services\PluginFilterManager;

/**
 * Apply a filter for app-global filters.
 * 
 * @param string $tag
 * @param mixed $value
 * @param mixed ...$args
 * @return mixed
 */
function apply_filters(string $tag, $value, ...$args)
{
    if (preg_match('/\\A([a-z][a-z0-9_-]{1,63})\\/([a-z][a-z0-9_-]{1,63})\\z/', $tag, $matches) === 1) {
        return app(PluginFilterManager::class)->apply($matches[1], $matches[2], $value, $args);
    }

    $manager = app(FilterManager::class);
    return $manager->applyFilters($tag, $value, ...$args);
}

/**
 * Add a filter to app-global filters.
 * 
 * @param string $tag
 * @param callable $callback
 * @param int $priority
 * @return void
 */
function add_filter(string $tag, callable $callback, int $priority = 10,$accepted_args = 1)
{
    $manager = app(FilterManager::class);
    $manager->addFilter($tag, $callback, $priority, $accepted_args );
}

/**
 * Apply a filter scoped to a plugin.
 * 
 * @param string $pluginName
 * @param string $tag
 * @param mixed $value
 * @param mixed ...$args
 * @return mixed
 */
function apply_plugin_filters(string $pluginName, string $tag, $value, ...$args)
{
    $pluginManagers = app(PluginFilterManager::class);
    return $pluginManagers->apply($pluginName, $tag, $value, $args);
}

/**
 * Add a filter scoped to a plugin.
 * 
 * @param string $pluginName
 * @param string $tag
 * @param callable $callback
 * @param int $priority
 * @return void
 */
function add_plugin_filter(string $pluginName, string $tag, callable $callback, int $priority = 10,int $accepted_args = 1)
{
    throw new \LogicException('Plugin filter callbacks must run in the isolated plugin service, not inside Core.');
}
