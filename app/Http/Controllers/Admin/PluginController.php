<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PluginPackageManager;
use App\Services\PluginSupervisorManager;
use Illuminate\Http\Request;
use RuntimeException;

final class PluginController extends Controller
{
    public function index(PluginSupervisorManager $supervisor)
    {
        try {
            $instances = $supervisor->instances();
            $registryAvailable = true;
        } catch (RuntimeException $exception) {
            report($exception);
            $instances = [];
            $registryAvailable = false;
        }

        $plugins = collect($instances)->map(static fn (array $instance): array => [
            'name' => $instance['plugin'] . ' · ' . $instance['instance_id'],
            'plugin' => $instance['plugin'],
            'instance_id' => $instance['instance_id'],
            'enabled' => $instance['status'] === 'running',
            'status' => $instance['status'],
            'version' => $instance['version'] ?? 'managed by supervisor',
            'type' => 'application',
            'dependencies' => [],
            'activated' => false,
        ]);

        return view('admin.plugins.index', compact('plugins', 'registryAvailable'));
    }

    public function upload(Request $request, PluginPackageManager $packages)
    {
        $request->validate([
            'plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ]);

        try {
            $package = $packages->install($request->file('plugin_zip'));
        } catch (RuntimeException|\\JsonException $exception) {
            report($exception);
            return back()->withErrors([
                'plugin_zip' => 'Plugin package validation or installation failed: ' . $exception->getMessage(),
            ]);
        }

        return redirect()->route('admin.plugins.index')->with(
            'success',
            'Plugin package ' . $package['id'] . ' ' . $package['version'] . ' was securely staged. The host PluginSupervisorManager must provision and health-check an instance before Core can call it.'
        );
    }
}
