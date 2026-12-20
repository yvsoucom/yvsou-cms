<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class SystemdPluginRuntimeDriver implements PluginRuntimeDriver
{
    public function status(string $pluginId): array
    {
        $result = $this->run($pluginId, 'show', [
            '--property=ActiveState,SubState,MainPID,Result',
            '--value',
        ]);

        $values = preg_split('/\R/', trim($result->output())) ?: [];

        return [
            'active_state' => $values[0] ?? 'unknown',
            'sub_state' => $values[1] ?? 'unknown',
            'main_pid' => isset($values[2]) && ctype_digit($values[2]) ? (int) $values[2] : 0,
            'result' => $values[3] ?? 'unknown',
        ];
    }

    public function start(string $pluginId): void
    {
        $this->run($pluginId, 'start');
    }

    public function stop(string $pluginId): void
    {
        $this->run($pluginId, 'stop');
    }

    public function restart(string $pluginId): void
    {
        $this->run($pluginId, 'restart');
    }

    private function run(string $pluginId, string $verb, array $arguments = [])
    {
        $unit = $this->unitName($pluginId);
        $timeout = max(1, (int) config('plugin_runtime.systemd.command_timeout', 10));

        // Process receives an argument vector; no shell, plugin-provided command,
        // path, environment, or unit name is ever evaluated.
        $result = Process::timeout($timeout)->run([
            '/usr/bin/systemctl',
            $verb,
            ...$arguments,
            $unit,
        ]);

        if ($result->failed()) {
            throw new RuntimeException('Plugin runtime systemd operation failed.');
        }

        return $result;
    }

    private function unitName(string $pluginId): string
    {
        if (! preg_match('/\A[a-z][a-z0-9-]{1,62}\z/D', $pluginId)) {
            throw new RuntimeException('Invalid plugin identifier.');
        }

        $allowed = config('plugin_runtime.allowed_plugins', []);
        if (! is_array($allowed) || ! in_array($pluginId, $allowed, true)) {
            throw new RuntimeException('Plugin is not allowlisted for runtime control.');
        }

        $prefix = (string) config('plugin_runtime.systemd.unit_prefix', 'yvsou-plugin@');
        if ($prefix !== 'yvsou-plugin@') {
            throw new RuntimeException('Unsupported systemd unit prefix.');
        }

        return $prefix.$pluginId.'.service';
    }
}
