<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\\Services;

use RuntimeException;

/**
 * Core-owned, file-backed durable plugin identity store.
 *
 * A stable sidecar lock file is used because locking the JSON file itself is
 * unsafe across atomic rename: another process could lock the replacement inode.
 */
final class PluginRegistrationFileStore
{
    public function __construct(private readonly ?string $directory = null)
    {
    }

    /** @template T @param callable(array<string, mixed>&):T $callback @return T */
    public function synchronized(callable $callback): mixed
    {
        $directory = $this->directory ?? storage_path('app/private/plugin-registrations');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Plugin registration storage is unavailable.');
        }
        @chmod($directory, 0700);
        $lockPath = $directory . DIRECTORY_SEPARATOR . '.registry.lock';
        $lock = @fopen($lockPath, 'c+b');
        if ($lock === false) {
            throw new RuntimeException('Plugin registration lock is unavailable.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not lock plugin registration storage.');
            }
            @chmod($lockPath, 0600);
            $path = $directory . DIRECTORY_SEPARATOR . 'registry.json';
            $data = $this->read($path);
            $result = $callback($data);
            $this->write($path, $data);
            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    private function read(string $path): array
    {
        if (!is_file($path)) {
            return ['version' => 1, 'next_id' => 1, 'registrations' => []];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw)) {
            throw new RuntimeException('Plugin registration storage cannot be read.');
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\\JsonException $exception) {
            throw new RuntimeException('Plugin registration storage is corrupt; refusing to continue.', 0, $exception);
        }
        if (!is_array($data) || ($data['version'] ?? null) !== 1
            || !is_int($data['next_id'] ?? null) || !is_array($data['registrations'] ?? null)) {
            throw new RuntimeException('Plugin registration storage has an unsupported format.');
        }
        return $data;
    }

    /** @param array<string, mixed> $data */
    private function write(string $path, array $data): void
    {
        try {
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\\n";
        } catch (\\JsonException $exception) {
            throw new RuntimeException('Plugin registration data could not be encoded.', 0, $exception);
        }
        $temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
        $handle = @fopen($temporary, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Could not create temporary plugin registration file.');
        }
        try {
            @chmod($temporary, 0600);
            $length = strlen($json);
            $written = 0;
            while ($written < $length) {
                $count = fwrite($handle, substr($json, $written));
                if ($count === false || $count === 0) {
                    throw new RuntimeException('Could not write plugin registration file.');
                }
                $written += $count;
            }
            if (!fflush($handle)) {
                throw new RuntimeException('Could not flush plugin registration file.');
            }
            if (function_exists('fsync') && !fsync($handle)) {
                throw new RuntimeException('Could not sync plugin registration file.');
            }
        } finally {
            fclose($handle);
        }
        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Could not atomically replace plugin registration file.');
        }
        @chmod($path, 0600);
    }
}
