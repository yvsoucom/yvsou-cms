<?php
/**
 * SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
 
 * SPDX-FileContributor: Lican Huang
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



use function App\Helpers\add_plugin_filter;

$pluginName = 'DefaultTheme';

// Add a filter to modify greetings only for this plugin
/*. usage example
$post_title = apply_plugin_filters(
                'DefaultTheme',
                'post_version',
                $post_title,          // base value
                $lastVersion    // dynamic arg  
            );
*/

app(PluginFilterManager::class)->getManager($pluginName)->addFilter('post_version', function ($title, $lastVersion) {
    return $title . "<ins> Version {$lastVersion} </ins>";
}, 10, 2); // 2 accepted arguments
