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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class PluginController extends Controller
{
    public function index()
    {
        $plugins = collect(File::directories(base_path('plugins')))
            ->map(function ($dir) {
                $meta = @json_decode(@file_get_contents($dir . '/plugin.json'), true);

                return [
                    'name' => basename($dir),
                    'enabled' => file_exists($dir . '/enabled.flag'),
                    'version' => $meta['version'] ?? 'unknown',
                    'type' => $meta['type'] ?? 'unknown',
                    'dependencies' => $meta['require'] ?? [],
                ];
            });

        return view('admin.plugins.index', compact('plugins'));
    }


    public function toggle(string $plugin)
    {
        abort_unless(preg_match('/\\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\\z/D', $plugin) === 1, 404);

        $pluginPath = base_path("plugins/{$plugin}");
        abort_unless(File::isDirectory($pluginPath), 404);

        $flag = $pluginPath . '/enabled.flag';
        if (file_exists($flag)) {
            // Legacy enabled flags are inert while in-process loading is disabled.
            // Permit removing one so an administrator can always fail closed.
            abort_unless(@unlink($flag), 500, 'The plugin enabled state could not be changed.');
            $this->clearPluginCaches();

            return back();
        }

        // Creating an enabled flag is not activation. Do not imply success until
        // the isolated runtime supervisor and delegated identity channel exist.
        abort(503, 'Plugin activation is unavailable until the isolated runtime supervisor is configured.');
    }

    public function destroy(string $plugin)
    {
        abort_unless(preg_match('/\\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\\z/D', $plugin) === 1, 404);


        $pluginPath = base_path("plugins/{$plugin}");
        abort_unless(File::isDirectory($pluginPath), 404);
        abort_if(file_exists($pluginPath . '/enabled.flag'), 403);

        abort_unless(File::deleteDirectory($pluginPath), 500, 'The plugin directory could not be removed.');
        $this->clearPluginCaches();

        return back();
    }



    private function clearPluginCaches(): void
    {
        foreach (['config:clear', 'route:clear', 'view:clear'] as $command) {
            $exitCode = Artisan::call($command);
            if ($exitCode !== 0) {
                Log::error('Plugin cache refresh failed.', [
                    'command' => $command,
                    'output' => Artisan::output(),
                ]);
                throw new \RuntimeException("Unable to run {$command} after changing plugin state.");
            }
        }
    }

    public function upload(Request $request)
    {
        // Do not extract plugin code into the Core application or run plugin
        // migrations against the Core database. Installation must be handled
        // by the isolated runtime deployment path, which is not ready yet.
        abort(503, 'Plugin installation is unavailable until isolated runtime deployment is configured.');
    }
}
