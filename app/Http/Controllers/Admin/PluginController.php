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
    public function index(PluginDatabaseManager $pluginDatabases, PluginRuntimeRegistry $runtimeRegistry)
    {
        $pluginsRoot = base_path('plugins');
        abort_if(is_link($pluginsRoot), 500, 'The plugin directory must not be a symbolic link.');
        $configuredPlugins = $pluginDatabases->configuredPlugins();
        $allDatabasePlugins = $pluginDatabases->allConfiguredPlugins();

        $plugins = collect(File::directories($pluginsRoot))
            ->filter(fn (string $dir): bool => !is_link($dir) && is_file($dir . '/plugin.json') && !is_link($dir . '/plugin.json'))
            ->map(function ($dir) use ($configuredPlugins, $allDatabasePlugins, $runtimeRegistry) {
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
                    'database_reconfirmation_required' => ($meta['type'] ?? null) === 'plugin'
                        && in_array($name, $allDatabasePlugins, true)
                        && !in_array($name, $configuredPlugins, true),
                    'requested_runtime_driver' => $runtimeRegistry->requestedDriver($name),
                ];
            });

        // Database configuration and plugin-owned data survive code removal.
        // Surface orphaned encrypted configurations so administrators can audit
        // retained records instead of silently hiding them from the manager.
        $installedNames = $plugins->pluck('name')->all();
        $orphanedDatabasePlugins = array_values(array_diff($allDatabasePlugins, $installedNames));
        return view('admin.plugins.index', compact('plugins', 'orphanedDatabasePlugins'));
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
            'username' => ['required_if:driver,mysql', 'nullable', 'regex:/\A[A-Za-z0-9_.@%-]{1,128}\z/D'],
            'password' => ['required_if:driver,mysql', 'string', 'min:1', 'max:4096'],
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



    /**
     * Save only the administrator's requested runtime driver. This endpoint
     * does not install a runtime, contact a supervisor, or activate the plugin.
     */
    public function configureRuntime(Request $request, string $plugin, PluginRuntimeRegistry $runtimeRegistry)
    {
        abort_unless(preg_match('/\\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\\z/D', $plugin) === 1, 404);
        abort_if($plugin === 'DefaultTheme', 403);

        $pluginsRoot = base_path('plugins');
        abort_if(is_link($pluginsRoot) || !is_dir($pluginsRoot), 500, 'The plugin directory is unsafe or unavailable.');
        $pluginPath = $pluginsRoot . DIRECTORY_SEPARATOR . $plugin;
        $manifestPath = $pluginPath . DIRECTORY_SEPARATOR . 'plugin.json';
        abort_if(is_link($pluginPath) || is_link($manifestPath) || !is_dir($pluginPath) || !is_file($manifestPath), 404);

        $metadata = json_decode((string) file_get_contents($manifestPath), true);
        abort_unless(is_array($metadata) && ($metadata['type'] ?? null) === 'plugin', 409, 'Only application plugins can have a backend runtime.');

        $payload = $request->validate([
            'driver' => ['required', 'in:process,podman,docker'],
        ]);

        $runtimeRegistry->setRequestedDriver($plugin, $payload['driver']);

        return back()->with('success', 'Runtime preference saved. No instance was created or started; supervisor capability verification is not yet available.');
    }

    public function toggle(string $plugin, PluginDatabaseManager $pluginDatabases)
    {
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) === 1, 404);
        abort_if($plugin === 'DefaultTheme', 403);

        $pluginsRoot = base_path('plugins');
        abort_if(is_link($pluginsRoot) || !is_dir($pluginsRoot), 500, 'The plugin directory is unsafe or unavailable.');
        $realPluginsRoot = realpath($pluginsRoot);
        $pluginPath = $pluginsRoot . DIRECTORY_SEPARATOR . $plugin;
        $realPluginPath = realpath($pluginPath);
        abort_unless(
            $realPluginsRoot !== false
            && !is_link($pluginPath)
            && is_dir($pluginPath)
            && $realPluginPath !== false
            && dirname($realPluginPath) === $realPluginsRoot,
            404
        );
        $pluginPath = $realPluginPath;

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

    public function destroy(
        string $plugin,
        PluginRuntimeRegistry $runtimeRegistry,
        PluginDatabaseManager $pluginDatabases
    )
    {
        abort_unless(preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) === 1, 404);
        abort_if($plugin === 'DefaultTheme', 403);

        $lock = $this->acquirePluginLifecycleLock();
        try {
            $pluginsRoot = base_path('plugins');
            abort_if(is_link($pluginsRoot) || !is_dir($pluginsRoot), 500, 'The plugin directory is unsafe or unavailable.');
            $realPluginsRoot = realpath($pluginsRoot);
            $pluginPath = $pluginsRoot . DIRECTORY_SEPARATOR . $plugin;
            abort_unless($realPluginsRoot !== false, 500, 'The plugin directory is unavailable.');
            abort_if(is_link($pluginPath), 403, 'A symbolic-link plugin path cannot be removed.');

            // A prior request may have been interrupted after invalidating the runtime
            // or midway through filesystem cleanup. Treat an already absent package as
            // a successful, idempotent removal while still reconciling retained state.
            if (!file_exists($pluginPath)) {
                $pluginDatabases->markCredentialsForReconfirmation($plugin);
                $runtimeRegistry->invalidateForCodeRemoval($plugin);
                $this->clearPluginCaches();

                return back();
            }

            $realPluginPath = realpath($pluginPath);
            abort_unless(
                is_dir($pluginPath)
                && $realPluginPath !== false
                && dirname($realPluginPath) === $realPluginsRoot,
                404
            );
            $pluginPath = $realPluginPath;
            abort_if(is_link($pluginPath . '/enabled.flag'), 403);
            abort_if(file_exists($pluginPath . '/enabled.flag'), 403);

            // Preserve encrypted credentials and plugin-owned data, but require an
            // administrator to reconfirm credentials before future code can use them.
            $pluginDatabases->markCredentialsForReconfirmation($plugin);

            // Revoke all prior runtime verification before removing code. If deletion
            // subsequently fails, the plugin remains safely disabled.
            $runtimeRegistry->invalidateForCodeRemoval($plugin);

            abort_unless(File::deleteDirectory($pluginPath), 500, 'The plugin directory could not be removed.');
            $this->clearPluginCaches();

            return back();
        } finally {
            $this->releasePluginLifecycleLock($lock);
        }
    }

    /** Acquire the process-shared lock used by plugin package installation/removal. */
    private function acquirePluginLifecycleLock()
    {
        $privateApp = storage_path('app/private');
        $lockDir = $privateApp . DIRECTORY_SEPARATOR . 'plugin-install-locks';
        abort_if(is_link(base_path('storage')) || is_link(storage_path('app')) || is_link($privateApp) || is_link($lockDir), 500, 'Plugin lifecycle lock storage is unsafe.');
        File::ensureDirectoryExists($lockDir, 0700, true);
        @chmod($lockDir, 0700);

        $realPrivateApp = realpath($privateApp);
        $realLockDir = realpath($lockDir);
        abort_if($realPrivateApp === false || $realLockDir === false || dirname($realLockDir) !== $realPrivateApp, 500, 'Plugin lifecycle lock storage escaped its private directory.');
        $lockPath = $realLockDir . DIRECTORY_SEPARATOR . 'install.lock';
        abort_if(is_link($lockPath), 500, 'Plugin lifecycle lock file is unsafe.');
        $handle = @fopen($lockPath, 'c');
        abort_if($handle === false, 500, 'Plugin lifecycle lock is unavailable.');
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            abort(500, 'Unable to acquire the plugin lifecycle lock.');
        }

        return $handle;
    }

    /** Release a plugin lifecycle lock acquired by acquirePluginLifecycleLock(). */
    private function releasePluginLifecycleLock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Remove only stale, application-generated staging directories.
     *
     * A worker can be terminated before its finally block runs. Keep recent
     * staging trees untouched, and refuse cleanup if any entry is a symlink or
     * special file so recursive deletion cannot escape the plugin root.
     */
    private function cleanupStalePluginStagingDirectories(string $realPluginsRoot): void
    {
        $canonicalRoot = realpath($realPluginsRoot);
        if ($canonicalRoot === false || !is_dir($canonicalRoot) || is_link($realPluginsRoot)) {
            throw new \RuntimeException('The plugin staging root is unsafe.');
        }

        $children = scandir($canonicalRoot);
        if ($children === false) {
            throw new \RuntimeException('Unable to inspect plugin staging directories.');
        }

        foreach ($children as $child) {
            if ($child === '.' || $child === '..') {
                continue;
            }

            $candidate = $canonicalRoot . DIRECTORY_SEPARATOR . $child;
            $name = basename($candidate);
            if (!is_dir($candidate)) {
                continue;
            }
            if (preg_match('/\A\.install-[a-f0-9]{32}\z/D', $name) !== 1 || is_link($candidate)) {
                continue;
            }

            $realCandidate = realpath($candidate);
            if ($realCandidate === false || dirname($realCandidate) !== $canonicalRoot) {
                continue;
            }

            $modifiedAt = @filemtime($realCandidate);
            if ($modifiedAt === false || $modifiedAt > time() - 86400) {
                continue;
            }

            $safeTree = true;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($realCandidate, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $entry) {
                $entryPath = $entry->getPathname();
                if (is_link($entryPath) || (!$entry->isDir() && !$entry->isFile())) {
                    $safeTree = false;
                    break;
                }
            }

            if ($safeTree) {
                File::deleteDirectory($realCandidate);
            }
        }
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

    public function upload(Request $request, PluginRuntimeRegistry $runtimeRegistry, PluginDatabaseManager $pluginDatabases)
    {
        $request->validate([
            'plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ]);

        $file = $request->file('plugin_zip');
        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            return back()->withErrors(['plugin_zip' => 'The uploaded ZIP archive could not be opened.']);
        }

        $pluginsDir = base_path('plugins');
        abort_if(is_link($pluginsDir), 500, 'The plugin directory must not be a symbolic link.');
        File::ensureDirectoryExists($pluginsDir);
        $realPluginsDir = realpath($pluginsDir);
        abort_if($realPluginsDir === false || !is_dir($realPluginsDir), 500, 'The plugin directory is unavailable.');

        $lockDir = storage_path('app/private/plugin-install-locks');
        abort_if(is_link(base_path('storage')) || is_link(storage_path('app')) || is_link(storage_path('app/private')) || is_link($lockDir), 500, 'Plugin installation lock storage is unsafe.');
        File::ensureDirectoryExists($lockDir, 0700, true);
        @chmod($lockDir, 0700);
        $realPrivateApp = realpath(storage_path('app/private'));
        $realLockDir = realpath($lockDir);
        abort_if($realPrivateApp === false || $realLockDir === false || dirname($realLockDir) !== $realPrivateApp, 500, 'Plugin installation lock storage escaped its private directory.');
        $lockPath = $realLockDir . DIRECTORY_SEPARATOR . 'install.lock';
        abort_if(is_link($lockPath), 500, 'Plugin installation lock file is unsafe.');
        $lock = @fopen($lockPath, 'c');
        abort_if($lock === false, 500, 'Plugin installation lock is unavailable.');

        $staging = null;
        $zipClosed = false;
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Unable to acquire the plugin installation lock.');
            }

            // Recover staging directories left by a killed PHP worker. Only old,
            // application-generated names inside the canonical plugins root qualify.
            $this->cleanupStalePluginStagingDirectories($realPluginsDir);

            $entries = [];
            $seenPaths = [];
            $totalUncompressedBytes = 0;
            $rootName = null;

            if ($zip->numFiles < 1 || $zip->numFiles > 2000) {
                throw new \RuntimeException('The archive has an invalid number of entries.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (!is_string($entryName) || $entryName === '' || str_contains($entryName, "\0") || str_contains($entryName, '\\')) {
                    throw new \RuntimeException('The archive contains an invalid entry name.');
                }

                $isDirectory = str_ends_with($entryName, '/');
                $trimmed = rtrim($entryName, '/');
                $segments = explode('/', $trimmed);
                if (
                    $trimmed === ''
                    || str_starts_with($entryName, '/')
                    || preg_match('/\A[A-Za-z]:/', $entryName) === 1
                    || in_array('', $segments, true)
                    || in_array('.', $segments, true)
                    || in_array('..', $segments, true)
                    || preg_match('/[\x00-\x1F\x7F]/', $entryName) === 1
                ) {
                    throw new \RuntimeException('The archive contains an unsafe path.');
                }

                foreach ($segments as $segment) {
                    if (
                        str_contains($segment, ':')
                        || preg_match('/[. ]\\z/', $segment) === 1
                        || preg_match('/\\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\\..*)?\\z/i', $segment) === 1
                    ) {
                        throw new \RuntimeException('The archive contains a path segment that is not portable or safe.');
                    }
                }

                $rootName ??= $segments[0];
                if ($segments[0] !== $rootName || (count($segments) < 2 && !$isDirectory)) {
                    throw new \RuntimeException('The archive must contain exactly one top-level plugin directory.');
                }

                $canonicalPath = strtolower(implode('/', $segments));
                if ($canonicalPath === strtolower($rootName . '/enabled.flag')) {
                    throw new \RuntimeException('Plugin packages cannot include a legacy activation marker.');
                }
                if (isset($seenPaths[$canonicalPath])) {
                    throw new \RuntimeException('The archive contains duplicate or case-colliding paths.');
                }
                $seenPaths[$canonicalPath] = true;

                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    throw new \RuntimeException('The archive entry metadata is invalid.');
                }
                $size = (int) ($stat['size'] ?? -1);
                $compressedSize = (int) ($stat['comp_size'] ?? -1);
                if ($size < 0 || $compressedSize < 0) {
                    throw new \RuntimeException('The archive entry sizes are invalid.');
                }
                if (!$isDirectory) {
                    $totalUncompressedBytes += $size;
                    if ($size > 52428800 || $totalUncompressedBytes > 104857600) {
                        throw new \RuntimeException('The archive exceeds the allowed expanded size.');
                    }
                    if ($size > 1048576 && ($compressedSize === 0 || $size > max(1048576, $compressedSize * 200))) {
                        throw new \RuntimeException('The archive contains an excessive compression ratio.');
                    }
                }

                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
                    $fileType = (($attributes >> 16) & 0170000);
                    $expectedType = $isDirectory ? 0040000 : 0100000;
                    if ($fileType !== 0 && $fileType !== $expectedType) {
                        throw new \RuntimeException('The archive contains a special file or symbolic link.');
                    }
                }

                $entries[] = $entryName;
            }

            if (!is_string($rootName)
                || preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $rootName) !== 1
                || $rootName === 'DefaultTheme') {
                throw new \RuntimeException('The plugin directory name is invalid.');
            }

            $destination = $realPluginsDir . DIRECTORY_SEPARATOR . $rootName;
            if (is_link($destination) || file_exists($destination)) {
                throw new \RuntimeException('A plugin with this name already exists. Remove it before installing a new package.');
            }

            $staging = $realPluginsDir . DIRECTORY_SEPARATOR . '.install-' . bin2hex(random_bytes(16));
            if (!mkdir($staging, 0700)) {
                throw new \RuntimeException('Unable to create a private plugin staging directory.');
            }
            $realStaging = realpath($staging);
            if ($realStaging === false || dirname($realStaging) !== $realPluginsDir || is_link($staging)) {
                throw new \RuntimeException('The plugin staging directory is unsafe.');
            }

            if (!$zip->extractTo($realStaging, $entries)) {
                throw new \RuntimeException('The plugin archive could not be extracted.');
            }
            $zip->close();
            $zipClosed = true;

            $stagedPlugin = $realStaging . DIRECTORY_SEPARATOR . $rootName;
            $manifestPath = $stagedPlugin . DIRECTORY_SEPARATOR . 'plugin.json';
            if (is_link($stagedPlugin) || !is_dir($stagedPlugin)
                || is_link($manifestPath) || !is_file($manifestPath)
                || dirname(realpath($manifestPath) ?: '') !== realpath($stagedPlugin)) {
                throw new \RuntimeException('The archive does not contain a safe plugin manifest at its root.');
            }

            $metadata = json_decode((string) File::get($manifestPath), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($metadata)
                || ($metadata['name'] ?? null) !== $rootName
                || ($metadata['type'] ?? null) !== 'plugin') {
                throw new \RuntimeException('The plugin manifest name and type must match the package directory.');
            }

            // Require explicit credential reconfirmation before different code can
            // inherit any database credentials retained under this plugin name.
            $pluginDatabases->markCredentialsForReconfirmation($rootName);

            // Invalidate any previous runtime identity before publishing new code.
            // The generation remains disabled; no upload path can activate a plugin.
            $runtimeRegistry->invalidateForCodeRemoval($rootName);

            if (is_link($destination) || file_exists($destination)) {
                throw new \RuntimeException('The plugin destination changed during installation.');
            }
            if (!@rename($stagedPlugin, $destination)) {
                throw new \RuntimeException('Unable to atomically publish the validated plugin package.');
            }

            File::deleteDirectory($realStaging);
            $staging = null;
            $this->clearPluginCaches();

            return back()->with('success', 'Plugin uploaded successfully. The plugin remains disabled until its isolated runtime is deployed and verified.');
        } catch (\Throwable $exception) {
            if (!$zipClosed) {
                $zip->close();
            }
            if (is_string($staging) && is_dir($staging) && !is_link($staging)) {
                File::deleteDirectory($staging);
            }
            report($exception);

            return back()->withErrors(['plugin_zip' => 'Plugin installation failed. Check the application log for details.']);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
