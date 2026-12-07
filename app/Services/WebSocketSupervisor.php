<?php
/**
 * SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * @created 2026-01-07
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


namespace App\Services;

class WebSocketSupervisor
{
    public static function generateConfig($driver)
    {
        $base = base_path('ws');
        $confPath = storage_path("ws-{$driver}.conf");

        if ($driver === 'swoole') {
            $template = <<<INI
[program:yvsou-ws]
command=php {$base}/swoole-server.php
directory={$base}
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/yvsou/ws.log
INI;
        } else {
            $template = <<<INI
[program:yvsou-ws]
command=php {$base}/workerman-server.php start
directory={$base}
autostart=true
autorestart=true
user=www-data
INI;
        }

        file_put_contents($confPath, $template);
        return $confPath;
    }
}
