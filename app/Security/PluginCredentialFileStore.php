<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Security;

use RuntimeException;

/**
 * File-backed short-lived plugin bearer credentials.
 * All Core workers on one host must share this local filesystem.
 */
final class PluginCredentialFileStore
{
    public function put(string $tokenHash, array $record): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $tokenHash)
            || !isset($record['registration_id'], $record['key_id'], $record['scopes'], $record['credential_generation'], $record['expires_at'])
            || !is_string($record['registration_id']) || !is_string($record['key_id'])
            || !is_array($record['scopes']) || !is_int($record['credential_generation'])
            || !is_int($record['expires_at']) || $record['expires_at'] <= time()) {
            throw new RuntimeException('Invalid plugin credential record.');
        }

        $this->synchronized(function (array &$data) use ($tokenHash, $record): void {
            $record['kind'] = $record['kind'] ?? 'plugin_api_bearer';
            $data['credentials'][$tokenHash] = $record;
        });
    }

    public function putDelegation(string $tokenHash, array $record): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $tokenHash)
            || !isset($record['registration_id'], $record['key_id'], $record['audience'], $record['subject_id'],
                $record['scopes'], $record['credential_generation'], $record['expires_at'])
            || !is_string($record['registration_id']) || !is_string($record['key_id'])
            || !is_string($record['audience']) || !preg_match('/\\A[a-z][a-z0-9_-]{1,63}\\z/D', $record['audience'])
            || !is_int($record['subject_id']) || $record['subject_id'] < 1
            || !is_array($record['scopes']) || array_filter($record['scopes'], 'is_string') !== $record['scopes']
            || !is_int($record['credential_generation'])
            || !is_int($record['expires_at']) || $record['expires_at'] <= time()) {
            throw new RuntimeException('Invalid plugin delegation record.');
        }
        $record['kind'] = 'user_delegation';
        $this->synchronized(function (array &$data) use ($tokenHash, $record): void {
            $data['credentials'][$tokenHash] = $record;
        });
    }

    /** Atomically consume a one-time delegation token for its exact plugin audience. */
    public function consumeDelegation(string $tokenHash, string $audience): ?array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $tokenHash)
            || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $audience)) return null;

        return $this->synchronized(function (array &$data) use ($tokenHash, $audience): ?array {
            $record = $data['credentials'][$tokenHash] ?? null;
            if (!is_array($record) || ($record['kind'] ?? null) !== 'user_delegation'
                || !hash_equals((string) ($record['audience'] ?? ''), $audience)
                || !is_int($record['expires_at'] ?? null) || $record['expires_at'] <= time()) {
                return null;
            }
            unset($data['credentials'][$tokenHash]);
            return $record;
        });
    }

    public function get(string $tokenHash): ?array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $tokenHash)) return null;
        return $this->synchronized(function (array &$data) use ($tokenHash): ?array {
            $record = $data['credentials'][$tokenHash] ?? null;
            return is_array($record) ? $record : null;
        });
    }

    private function synchronized(callable $callback): mixed
    {
        $directory = config('plugins.credential_path');
        if (!is_string($directory) || $directory === '') {
            throw new RuntimeException('Plugin credential storage is not configured.');
        }

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if ($directory === '') throw new RuntimeException('Plugin credential storage path is invalid.');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Plugin credential storage is unavailable.');
        }
        if (is_link($directory) || !@chmod($directory, 0700)) {
            throw new RuntimeException('Plugin credential storage directory is unsafe.');
        }

        $lockPath = $directory . DIRECTORY_SEPARATOR . '.credential-ledger.lock';
        $ledgerPath = $directory . DIRECTORY_SEPARATOR . 'credential-ledger.json';
        if (is_link($lockPath) || is_link($ledgerPath)) {
            throw new RuntimeException('Plugin credential storage contains an unsafe symbolic link.');
        }

        $lock = @fopen($lockPath, 'c+b');
        if ($lock === false) throw new RuntimeException('Plugin credential lock is unavailable.');
        try {
            if (is_link($lockPath) || !@chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not safely lock plugin credential storage.');
            }

            $data = ['version' => 1, 'credentials' => []];
            if (is_link($ledgerPath)) throw new RuntimeException('Plugin credential ledger must not be a symbolic link.');
            if (is_file($ledgerPath)) {
                $raw = @file_get_contents($ledgerPath);
                if (!is_string($raw)) throw new RuntimeException('Plugin credential ledger cannot be read.');
                try {
                    $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $exception) {
                    throw new RuntimeException('Plugin credential ledger is corrupt; refusing to continue.', 0, $exception);
                }
                if (!is_array($decoded) || ($decoded['version'] ?? null) !== 1 || !is_array($decoded['credentials'] ?? null)) {
                    throw new RuntimeException('Plugin credential ledger has an unsupported format.');
                }
                foreach ($decoded['credentials'] as $hash => $entry) {
                    if (!is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/D', $hash)
                        || !is_array($entry) || !is_int($entry['expires_at'] ?? null)) {
                        throw new RuntimeException('Plugin credential ledger contains an invalid record.');
                    }
                    if ($entry['expires_at'] > time()) $data['credentials'][$hash] = $entry;
                }
            }

            $result = $callback($data);
            $this->write($ledgerPath, $directory, $data);
            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function write(string $path, string $directory, array $data): void
    {
        try {
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Plugin credential ledger could not be encoded.', 0, $exception);
        }
        $temporary = @tempnam($directory, '.credential-ledger-');
        if (!is_string($temporary)) throw new RuntimeException('Could not create temporary plugin credential ledger.');
        try {
            $handle = @fopen($temporary, 'wb');
            if ($handle === false) throw new RuntimeException('Could not open temporary plugin credential ledger.');
            try {
                if (!@chmod($temporary, 0600)) throw new RuntimeException('Could not protect temporary plugin credential ledger.');
                $length = strlen($json);
                $written = 0;
                while ($written < $length) {
                    $count = fwrite($handle, substr($json, $written));
                    if ($count === false || $count === 0) throw new RuntimeException('Could not write plugin credential ledger.');
                    $written += $count;
                }
                if (!fflush($handle)) throw new RuntimeException('Could not flush plugin credential ledger.');
                if (function_exists('fsync') && !fsync($handle)) throw new RuntimeException('Could not sync plugin credential ledger.');
            } finally {
                fclose($handle);
            }
            if (is_link($path) || !@rename($temporary, $path)) {
                throw new RuntimeException('Could not atomically replace plugin credential ledger.');
            }
            $temporary = '';
        } finally {
            if ($temporary !== '' && is_file($temporary)) @unlink($temporary);
        }
    }
}
