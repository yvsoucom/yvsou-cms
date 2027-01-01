<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Security;

use RuntimeException;

/** File-backed, reusable only for token minting, short-lived delegation sessions. */
final class PluginDelegationSessionFileStore
{
    public function put(string $hash, array $record): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $hash)
            || !is_int($record['expires_at'] ?? null) || $record['expires_at'] <= time()) {
            throw new RuntimeException('Invalid delegation session record.');
        }
        $this->mutate(function (array &$data) use ($hash, $record): void {
            $data[$hash] = $record;
        });
    }

    public function get(string $hash): ?array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $hash)) return null;
        return $this->mutate(function (array &$data) use ($hash): ?array {
            $record = $data[$hash] ?? null;
            return is_array($record) ? $record : null;
        });
    }

    public function delete(string $hash): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $hash)) return;
        $this->mutate(function (array &$data) use ($hash): void { unset($data[$hash]); });
    }

    private function mutate(callable $callback): mixed
    {
        $base = (string) config('plugins.credential_path');
        if ($base === '') throw new RuntimeException('Delegation session storage is not configured.');
        $dir = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'delegation-sessions';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Delegation session storage is unavailable.');
        }
        if (is_link($dir) || !@chmod($dir, 0700)) throw new RuntimeException('Delegation session directory is unsafe.');
        $lockPath = $dir . DIRECTORY_SEPARATOR . '.lock';
        $dataPath = $dir . DIRECTORY_SEPARATOR . 'sessions.json';
        if (is_link($lockPath) || is_link($dataPath)) throw new RuntimeException('Delegation session storage contains a symlink.');
        $lock = @fopen($lockPath, 'c+b');
        if ($lock === false) throw new RuntimeException('Delegation session lock is unavailable.');
        try {
            if (!@chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock delegation session storage.');
            $data = [];
            if (is_file($dataPath)) {
                $raw = @file_get_contents($dataPath);
                try { $decoded = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null; }
                catch (\JsonException $e) { throw new RuntimeException('Delegation session ledger is corrupt.', 0, $e); }
                if (!is_array($decoded)) throw new RuntimeException('Delegation session ledger is invalid.');
                foreach ($decoded as $key => $entry) {
                    if (is_string($key) && preg_match('/\A[a-f0-9]{64}\z/D', $key)
                        && is_array($entry) && is_int($entry['expires_at'] ?? null) && $entry['expires_at'] > time()) $data[$key] = $entry;
                }
            }
            $result = $callback($data);
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $tmp = tempnam($dir, '.sessions-');
            if (!is_string($tmp)) throw new RuntimeException('Cannot create delegation session ledger.');
            try {
                if (!chmod($tmp, 0600) || file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)
                    || (function_exists('fsync') && ($h = fopen($tmp, 'rb')) && !fsync($h))) {
                    throw new RuntimeException('Cannot persist delegation session ledger.');
                }
                if (is_link($dataPath) || !rename($tmp, $dataPath)) throw new RuntimeException('Cannot atomically replace delegation session ledger.');
            } finally { if (is_file($tmp)) @unlink($tmp); }
            return $result;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
}
