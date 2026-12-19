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
use App\Services\Plugins\PluginDatabaseManager;
use App\Services\Plugins\PluginRuntimeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use ZipArchive;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class PluginController extends Controller
{
    public function index(PluginDatabaseManager $pluginDatabases)
    {
        $configuredPlugins = $pluginDatabases->configuredPlugins();

        $plugins = collect(File::directories(base_path('plugins')))
            ->filter(fn (string $dir): bool => !is_link($dir) && is_file($dir . '/plugin.json') && !is_link($dir . '/plugin.json'))
            ->map(function ($dir) use ($configuredPlugins) {
                $name = basename($dir);
                $meta = @json_decode(@file_get_contents($dir . '/plugin.json'), true);

                return [
                    'name' => $name,
                    'enabled' => false,
                    'legacy_enabled_flag' => is_file($dir . '/enabled.flag') && !is_link($dir . '/enabled.flag'),
                    'version' => $meta['version'] ?? 'unknown',
                    'type' => $meta['type'] ?? 'unknown',
                    'dependencies' => $meta['require'] ?? [],
                    'database_configured' => ($meta['type'] ?? null) === 'plugin'
                        ? in_array($name, $configuredPlugins, true)
                        : false,
                ];
            });

        return view('admin.plugins.index', compact('plugins'));
    }

    public function configureDatabase(
        Request $request,
        string $plugin,
        PluginDatabaseManager $pluginDatabases
    ) {
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) === 1, 404);

        $payload = $request->validate([
            'driver' => ['required', 'in:sqlite,mysql'],
            'host' => ['required_if:driver,mysql', 'nullable', 'string', 'max:255'],
            'port' => ['required_if:driver,mysql', 'nullable', 'integer', 'between:1,65535'],
            'database' => ['required_if:driver,mysql', 'nullable', 'string', 'regex:/\A[A-Za-z0-9_]{1,64}\z/D'],
            'username' => ['required_if:driver,mysql', 'nullable', 'string', 'max:128'],
            'password' => ['required_if:driver,mysql', 'nullable', 'string', 'max:4096'],
        ]);

        try {
            if ($payload['driver'] === 'sqlite') {
                $pluginDatabases->configureSqlite($plugin);
            } else {
                $pluginDatabases->configureMysql(
                    $plugin,
                    $payload['host'],
                    (int) $payload['port'],
                    $payload['database'],
                    $payload['username'],
                    $payload['password'],
                );
            }
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['database' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['database' => 'The plugin database could not be configured. Check the database settings and server logs.']);
        }

        return back()->with('success', 'The encrypted plugin database configuration was saved. Connectivity will be verified by the isolated runtime when available.');
    }


    public function toggle(string $plugin, PluginDatabaseManager $pluginDatabases)
    {
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) === 1, 404);
        abort_if($plugin === 'DefaultTheme', 403);

        $pluginPath = base_path("plugins/{$plugin}");
        abort_unless(File::isDirectory($pluginPath) && !is_link($pluginPath), 404);

        $flag = $pluginPath . '/enabled.flag';
        abort_if(is_link($flag), 403, 'A symbolic-link activation marker is not allowed.');
        $isEnabled = is_file($flag);

        // Disabling is always allowed. Application plugins remain blocked until
        // their isolated runtime and dedicated database lifecycle are implemented.
        if (!$isEnabled) {
            $metadataPath = $pluginPath . '/plugin.json';
            $metadata = is_file($metadataPath)
                ? json_decode((string) file_get_contents($metadataPath), true)
                : null;

            abort_unless(is_array($metadata), 422, 'The plugin manifest is invalid.');
            abort_unless(($metadata['type'] ?? null) === 'plugin', 409, 'Only application plugins with type plugin can be enabled. All plugin PHP must run outside the Core process.');
            abort_unless($pluginDatabases->isConfigured($plugin), 409, 'The plugin dedicated database must be configured before enabling it.');
            abort(409, 'The isolated plugin runtime is not implemented. This plugin must remain disabled until its external runtime is deployed and verified.');
        }

        $changed = $isEnabled ? @unlink($flag) : @touch($flag);
        abort_unless($changed, 500, 'The plugin enabled state could not be changed.');

        $this->clearPluginCaches();

        return back();
    }

    public function destroy(string $plugin, PluginRuntimeRegistry $runtimeRegistry)
    {
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) === 1, 404);
        abort_if($plugin === 'DefaultTheme', 403);

        $pluginPath = base_path("plugins/{$plugin}");
        abort_unless(File::isDirectory($pluginPath) && !is_link($pluginPath), 404);
        abort_if(is_link($pluginPath . '/enabled.flag'), 403);
        abort_if(file_exists($pluginPath . '/enabled.flag'), 403);

        // Revoke all prior runtime verification before removing code. If deletion
        // subsequently fails, the plugin remains safely disabled. Plugin-owned
        // database configuration and data are intentionally preserved.
        $runtimeRegistry->invalidateForCodeRemoval($plugin);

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
        $request->validate([
            'plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ]);

        $file = $request->file('plugin_zip');
        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            return back()->withErrors(['plugin_zip' => 'The uploaded ZIP archive could not be opened.']);
        }

        $entries = [];
        $totalUncompressedBytes = 0;
        $rootName = null;
        $hasRootFiles = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (!is_string($entryName) || $entryName === '' || str_contains($entryName, "\0")) {
                $zip->close();
                return back()->withErrors(['plugin_zip' => 'The archive contains an invalid entry name.']);
            }

            $normalized = str_replace('\\', '/', $entryName);
            $trimmed = rtrim($normalized, '/');
            $segments = explode('/', $trimmed);
            if (
                str_starts_with($normalized, '/')
                || preg_match('/\A[A-Za-z]:/', $normalized) === 1
                || in_array('..', $segments, true)
                || in_array('.', $segments, true)
            ) {
                $zip->close();
                return back()->withErrors(['plugin_zip' => 'The archive contains an unsafe path.']);
            }

            $stat = $zip->statIndex($i);
            $totalUncompressedBytes += (int) ($stat['size'] ?? 0);
            if ($totalUncompressedBytes > 104857600 || $zip->numFiles > 2000) {
                $zip->close();
                return back()->withErrors(['plugin_zip' => 'The archive exceeds the allowed expanded size or entry count.']);
            }

            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
                $fileType = (($attributes >> 16) & 0170000);
                if ($fileType === 0120000) {
                    $zip->close();
                    return back()->withErrors(['plugin_zip' => 'Symbolic links are not allowed in plugin archives.']);
                }
            }

            if (count($segments) > 1) {
                $rootName ??= $segments[0];
                if ($segments[0] !== $rootName) {
                    $hasRootFiles = true;
                }
            } elseif (str_ends_with($normalized, '/')) {
                $rootName ??= $segments[0];
                if ($segments[0] !== $rootName) {
                    $hasRootFiles = true;
                }
            } else {
                $hasRootFiles = true;
            }
            $entries[] = $normalized;
        }

        $hasSingleRoot = !$hasRootFiles && $rootName !== null;

        $pluginName = $hasSingleRoot
            ? $rootName
            : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        if (!is_string($pluginName) || preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $pluginName) !== 1 || $pluginName === 'DefaultTheme') {
            $zip->close();
            return back()->withErrors(['plugin_zip' => 'The plugin name must contain only letters, numbers, underscores, or hyphens.']);
        }

        $pluginsDir = base_path('plugins');
        abort_if(is_link($pluginsDir), 500, 'The plugin directory must not be a symbolic link.');
        $destination = $pluginsDir . DIRECTORY_SEPARATOR . $pluginName;
        abort_if(is_link($destination), 409, 'A symbolic-link plugin destination is not allowed.');
        if (File::exists($destination)) {
            $zip->close();
            return back()->withErrors(['plugin_zip' => 'A plugin with this name already exists. Disable and remove it before installing a replacement.']);
        }

        File::ensureDirectoryExists($pluginsDir);
        File::ensureDirectoryExists($destination);

        try {
            $extracted = $zip->extractTo($hasSingleRoot ? $pluginsDir : $destination, $entries);
            $zip->close();

            if (!$extracted || !File::exists($destination . '/plugin.json')) {
                throw new \RuntimeException('The archive does not contain a valid plugin.json at its plugin root.');
            }

            $metadata = json_decode((string) File::get($destination . '/plugin.json'), true);
            if (!is_array($metadata) || !isset($metadata['name'])) {
                throw new \RuntimeException('The plugin metadata file is invalid.');
            }

            // Upload only stages and validates plugin files. Never run plugin migrations
            // against the Core connection during upload; plugin database provisioning and
            // migrations require an explicit, isolated lifecycle.

            $this->clearPluginCaches();

            return back()->with('success', 'Plugin uploaded successfully.');
        } catch (\Throwable $exception) {
            $zip->close();
            File::deleteDirectory($destination);
            report($exception);

            return back()->withErrors(['plugin_zip' => 'Plugin installation failed. Check the application log for details.']);
        }
    }

}
