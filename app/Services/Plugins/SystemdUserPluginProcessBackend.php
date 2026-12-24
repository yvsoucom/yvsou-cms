<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Non-root backend for pre-installed systemd user units.
 *
 * This backend deliberately does not create units or change host policy. Unit
 * files must be provisioned out-of-band by the host administrator. User units
 * run with the hosting account's OS identity and therefore do not provide
 * per-plugin Unix-user isolation.
 */
final class SystemdUserPluginProcessBackend implements PluginProcessBackend
{
    private const TIMEOUT_SECONDS = 5.0;

    /** @param null|callable(list<string>,float):array{exit_code:int,stdout:string,stderr:string} $runner */
    public function __construct(
        private readonly ?\Closure $runner = null,
        private readonly string $systemctlBinary = '/usr/bin/systemctl',
    ) {
        if (!str_starts_with($this->systemctlBinary, '/') || basename($this->systemctlBinary) !== 'systemctl') {
            throw new RuntimeException('systemctl must be an absolute, fixed executable path.');
        }
    }

    public function start(string $instanceId): void
    {
        $this->mutate('start', $instanceId);
    }

    public function stop(string $instanceId): void
    {
        $this->mutate('stop', $instanceId);
    }

    public function restart(string $instanceId): void
    {
        $this->mutate('restart', $instanceId);
    }

    public function status(string $instanceId): array
    {
        $unit = $this->unitName($instanceId);
        $result = $this->run([
            $this->systemctlBinary,
            '--user',
            'show',
            '--no-pager',
            '--property=LoadState',
            '--property=ActiveState',
            '--property=SubState',
            $unit,
        ]);

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException('Unable to read plugin unit status.');
        }

        $properties = [];
        foreach (preg_split('/\r?\n/', trim($result['stdout'])) ?: [] as $line) {
            if (!str_contains($line, '=')) {
                throw new RuntimeException('systemd returned malformed unit status.');
            }
            [$key, $value] = explode('=', $line, 2);
            if (!in_array($key, ['LoadState', 'ActiveState', 'SubState'], true) || isset($properties[$key])) {
                throw new RuntimeException('systemd returned unexpected unit status properties.');
            }
            $properties[$key] = $value;
        }

        foreach (['LoadState', 'ActiveState', 'SubState'] as $required) {
            if (!isset($properties[$required]) || $properties[$required] === '') {
                throw new RuntimeException('systemd returned incomplete unit status.');
            }
        }

        return [
            'load_state' => $properties['LoadState'],
            'active_state' => $properties['ActiveState'],
            'sub_state' => $properties['SubState'],
            'running' => $properties['LoadState'] === 'loaded' && $properties['ActiveState'] === 'active',
        ];
    }

    private function mutate(string $operation, string $instanceId): void
    {
        if (!in_array($operation, ['start', 'stop', 'restart'], true)) {
            throw new RuntimeException('Unsupported systemd operation.');
        }

        $result = $this->run([
            $this->systemctlBinary,
            '--user',
            $operation,
            '--no-block',
            $this->unitName($instanceId),
        ]);

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException('systemd rejected the plugin lifecycle request.');
        }
    }

    private function unitName(string $instanceId): string
    {
        if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]{0,127}\z/D', $instanceId)) {
            throw new RuntimeException('Invalid immutable plugin instance identifier.');
        }

        return 'yvsou-plugin@' . $instanceId . '.service';
    }

    /** @param list<string> $command
     *  @return array{exit_code:int,stdout:string,stderr:string}
     */
    private function run(array $command): array
    {
        if ($this->runner !== null) {
            $result = ($this->runner)($command, self::TIMEOUT_SECONDS);
            if (!is_array($result) || !isset($result['exit_code'], $result['stdout'], $result['stderr'])
                || !is_int($result['exit_code']) || !is_string($result['stdout']) || !is_string($result['stderr'])) {
                throw new RuntimeException('Plugin process command runner returned an invalid result.');
            }

            return $result;
        }

        if (PHP_OS_FAMILY !== 'Linux') {
            throw new RuntimeException('The systemd user backend is available only on Linux.');
        }

        $process = new Process($command);
        $process->setTimeout(self::TIMEOUT_SECONDS);
        try {
            $process->run();
        } catch (\Throwable $exception) {
            throw new RuntimeException('Unable to execute the systemd user command.', 0, $exception);
        }

        if (strlen($process->getOutput()) > 8192 || strlen($process->getErrorOutput()) > 8192) {
            throw new RuntimeException('systemd command output exceeded the configured limit.');
        }

        return [
            'exit_code' => $process->getExitCode() ?? 1,
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ];
    }
}
