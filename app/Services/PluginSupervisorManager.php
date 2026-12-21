<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;
use JsonException;

/**
 * Reads observed plugin runtime state from the host Supervisor over a local
 * Linux abstract Unix socket. The socket name is public; SO_PEERCRED is the
 * server-identity check and the Supervisor independently authorizes Core.
 */
final class PluginSupervisorManager
{
    public const CONTROL_SOCKET = "@yvsou-plugin-supervisor-control";
    private const MAX_MESSAGE_BYTES = 65536;
    private const SOCKET_TIMEOUT_SECONDS = 3;
    private const HEARTBEAT_FRESHNESS_SECONDS = 90;

    /** Request-local snapshot; the Supervisor remains the sole authority. */
    private ?array $snapshot = null;

    public function __construct(private readonly ?Closure $requester = null)
    {
    }

    /** @return array<string, mixed> */
    public function getRunningInstance(string $plugin): array
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            throw new RuntimeException('Invalid plugin identifier.');
        }

        $matches = array_values(array_filter(
            $this->instances(),
            static fn (array $instance): bool => $instance['plugin'] === $plugin
                && $instance['status'] === 'running'
        ));

        if ($matches === []) {
            throw new RuntimeException('No healthy running instance is registered for this plugin.');
        }

        if (count($matches) !== 1) {
            throw new RuntimeException('Multiple running instances require an explicit routing policy.');
        }

        return $matches[0];
    }

    /** @return list<array{instance_id:string,plugin:string,status:string,heartbeat_at:int}> */
    public function instances(): array
    {
        if ($this->snapshot !== null) {
            return $this->snapshot;
        }

        $requestId = 'core-' . bin2hex(random_bytes(12));
        $response = ($this->requester ?? fn (array $request): array => $this->exchange($request))([
            'protocol_version' => 1,
            'request_id' => $requestId,
            'idempotency_key' => 'read-' . bin2hex(random_bytes(12)),
            'operation' => 'list',
        ]);

        if (
            ($response['protocol_version'] ?? null) !== 1 ||
            ($response['request_id'] ?? null) !== $requestId ||
            ($response['status'] ?? null) !== 'ok' ||
            ($response['code'] ?? null) !== 'ok' ||
            !is_array($response['data'] ?? null) ||
            !is_array($response['data']['instances'] ?? null) ||
            !is_int($response['data']['generation'] ?? null) ||
            !is_int($response['data']['updated_at'] ?? null)
        ) {
            throw new RuntimeException('Plugin Supervisor returned an invalid runtime snapshot.');
        }

        $now = time();
        if ($response['data']['updated_at'] > $now + 5 || $now - $response['data']['updated_at'] > self::HEARTBEAT_FRESHNESS_SECONDS) {
            throw new RuntimeException('Plugin Supervisor runtime snapshot is stale.');
        }

        if (count($response['data']['instances']) > 256) {
            throw new RuntimeException('Plugin Supervisor runtime snapshot exceeds the instance limit.');
        }

        $seen = [];
        $validated = [];
        foreach ($response['data']['instances'] as $instance) {
            if (
                !is_array($instance) ||
                !is_string($instance['instance_id'] ?? null) ||
                !is_string($instance['plugin'] ?? null) ||
                !is_string($instance['status'] ?? null) ||
                !is_int($instance['heartbeat_at'] ?? null) ||
                !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $instance['instance_id']) ||
                !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $instance['plugin']) ||
                !in_array($instance['status'], ['running', 'starting', 'stopping', 'stopped', 'failed', 'stale'], true) ||
                $instance['heartbeat_at'] <= 0 ||
                $instance['heartbeat_at'] > $now + 5 ||
                $now - $instance['heartbeat_at'] > self::HEARTBEAT_FRESHNESS_SECONDS
            ) {
                throw new RuntimeException('Plugin Supervisor runtime snapshot contains invalid instance metadata.');
            }

            if (isset($seen[$instance['instance_id']])) {
                throw new RuntimeException('Plugin Supervisor runtime snapshot contains duplicate instance IDs.');
            }
            $seen[$instance['instance_id']] = true;

            $validated[] = [
                'instance_id' => $instance['instance_id'],
                'plugin' => $instance['plugin'],
                'status' => $instance['status'],
                'heartbeat_at' => $instance['heartbeat_at'],
            ];
        }

        $this->snapshot = $validated;

        return $this->snapshot;
    }

    /** @param array<string, mixed> $request
     *  @return array<string, mixed>
     */
    private function exchange(array $request): array
    {
        if (
            PHP_OS_FAMILY !== 'Linux' ||
            !function_exists('socket_create') ||
            !function_exists('socket_get_option') ||
            !defined('SO_PEERCRED')
        ) {
            throw new RuntimeException('Authenticated Linux Supervisor IPC is unavailable.');
        }

        $socket = socket_create(AF_UNIX, SOCK_STREAM, 0);
        if ($socket === false) {
            throw new RuntimeException('Unable to create Supervisor control socket.');
        }

        try {
            if (
                !socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, [
                    'sec' => self::SOCKET_TIMEOUT_SECONDS,
                    'usec' => 0,
                ]) ||
                !socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, [
                    'sec' => self::SOCKET_TIMEOUT_SECONDS,
                    'usec' => 0,
                ])
            ) {
                throw new RuntimeException('Unable to enforce Supervisor IPC timeouts.');
            }

            // Linux abstract namespace addresses are NUL-prefixed in PHP.
            if (!@socket_connect($socket, "\0" . substr(self::CONTROL_SOCKET, 1))) {
                throw new RuntimeException('Plugin Supervisor control socket is unavailable.');
            }

            $credentials = @socket_get_option($socket, SOL_SOCKET, SO_PEERCRED);
            if (
                !is_array($credentials) ||
                !isset($credentials['uid'], $credentials['gid']) ||
                (int) $credentials['uid'] !== 0
            ) {
                throw new RuntimeException('Plugin Supervisor server identity verification failed.');
            }

            $encoded = json_encode($request, JSON_THROW_ON_ERROR) . "\n";
            if (strlen($encoded) > self::MAX_MESSAGE_BYTES) {
                throw new RuntimeException('Plugin Supervisor request exceeds the protocol limit.');
            }

            $offset = 0;
            $length = strlen($encoded);
            while ($offset < $length) {
                $sent = @socket_send($socket, substr($encoded, $offset), $length - $offset, 0);
                if (!is_int($sent) || $sent <= 0) {
                    throw new RuntimeException('Unable to send Supervisor control request.');
                }
                $offset += $sent;
            }

            $buffer = '';
            while (!str_contains($buffer, "\n")) {
                $chunk = '';
                $received = @socket_recv($socket, $chunk, min(8192, self::MAX_MESSAGE_BYTES + 1 - strlen($buffer)), 0);
                if (!is_int($received) || $received <= 0) {
                    throw new RuntimeException('Plugin Supervisor returned an incomplete response.');
                }
                $buffer .= $chunk;
                if (strlen($buffer) > self::MAX_MESSAGE_BYTES) {
                    throw new RuntimeException('Plugin Supervisor response exceeds the protocol limit.');
                }
            }

            $line = substr($buffer, 0, strpos($buffer, "\n"));
            if ($line === '') {
                throw new RuntimeException('Plugin Supervisor returned an empty response.');
            }

            try {
                $decoded = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new RuntimeException('Plugin Supervisor returned malformed JSON.', 0, $exception);
            }
            if (!is_array($decoded)) {
                throw new RuntimeException('Plugin Supervisor returned an invalid response.');
            }

            return $decoded;
        } finally {
            socket_close($socket);
        }
    }
}
