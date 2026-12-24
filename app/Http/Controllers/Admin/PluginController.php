<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PluginInstanceRegistry;
use App\Services\PluginPackageManager;
use Illuminate\Http\Request;
use Throwable;

final class PluginController extends Controller
{
    public function index(PluginInstanceRegistry $registry)
    {
        try {
            $instances = $registry->all();
            $registryAvailable = true;
        } catch (Throwable $exception) {
            report($exception);
            $instances = [];
            $registryAvailable = false;
        }

        $plugins = collect($instances)->map(static fn (array $instance): array => [
            'name' => $instance['plugin'] . ' · ' . $instance['instance_id'],
            'plugin' => $instance['plugin'],
            'instance_id' => $instance['instance_id'],
            'enabled' => (bool) $instance['enabled'] && $instance['health_status'] === 'healthy',
            'status' => $instance['health_status'],
            'version' => $instance['version'] ?? 'unknown',
            'type' => 'application',
            'dependencies' => [],
            'activated' => false,
            'endpoint' => $instance['endpoint'],
            'last_health_check_at' => $instance['last_health_check_at'],
            'last_latency_ms' => $instance['last_latency_ms'],
        ]);

        return view('admin.plugins.index', compact('plugins', 'registryAvailable'));
    }

    public function upload(Request $request, PluginPackageManager $packages)
    {
        $request->validate(['plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200']]);

        try {
            $package = $packages->install($request->file('plugin_zip'));
        } catch (\RuntimeException|\JsonException $exception) {
            report($exception);
            return back()->withErrors([
                'plugin_zip' => 'Plugin package validation or installation failed: ' . $exception->getMessage(),
            ]);
        }

        return redirect()->route('admin.plugins.index')->with(
            'success',
            'Plugin package ' . $package['id'] . ' ' . $package['version'] .
            ' was securely staged. Register its independent REST instance separately; Core does not manage its process lifecycle.'
        );
    }
}
