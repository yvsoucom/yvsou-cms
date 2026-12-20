<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
//
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class PluginController extends Controller
{
    public function index()
    {
        $plugins = collect(File::directories(base_path('plugins')))
            ->map(function ($dir) {
                $meta = @json_decode(@file_get_contents($dir . '/plugin.json'), true);

                return [
                    'name' => basename($dir),
                    'version' => $meta['version'] ?? 'unknown',
                    'type' => $meta['type'] ?? 'unknown',
                    'dependencies' => $meta['require'] ?? [],
                ];
            });

        return view('admin.plugins.index', compact('plugins'));
    }


    public function upload(Request $request)
    {
        // Do not extract plugin code into the Core application or run plugin
        // migrations against the Core database. Installation must be handled
        // by the isolated runtime deployment path, which is not ready yet.
        abort(503, 'Plugin installation is unavailable until isolated runtime deployment is configured.');
    }
}
