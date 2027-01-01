<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Security;

use Throwable;

/**
 * File-backed replay protection. All workers on a host coordinate through
 * one flock-protected ledger. A claim is successful only after atomic replacement.
 */
final class PluginRequestNonceStore
{
    public function claim(string $instanceId, string $keyId, string $nonce, int $ttlSeconds = 180): bool
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $instanceId)
            || !preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/D', $keyId)
            || !preg_match('/\A[A-Za-z0-9_-]{16,128}\z/D', $nonce)
            || $ttlSeconds < 1 || $ttlSeconds > 900) {
            return false;
        }

        $directory = config('plugins.nonce_path');
        if (!is_string($directory) || $directory === '') {
            return false;
        }

        $lockPath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.nonce-ledger.lock';
        $ledgerPath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'nonce-ledger.json';
        $lock = null;
        $temporary = null;

        try {
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                return false;
            }
            if (is_link($directory) || !@chmod($directory, 0700)) {
                return false;
            }
            if (is_link($directory) || is_link($lockPath) || is_link($ledgerPath)) {
                return false;
            }

            $lock = @fopen($lockPath, 'c+b');
            if ($lock === false || is_link($lockPath) || !@chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) {
                return false;
            }

            $ledger = [];
            if (is_link($ledgerPath)) {
                return false;
            }
            if (is_file($ledgerPath)) {
                $raw = @file_get_contents($ledgerPath);
                if (!is_string($raw)) {
                    return false;
                }
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    // Corruption must never reset replay history.
                    return false;
                }
                foreach ($decoded as $entry => $expiry) {
                    if (!is_string($entry) || !is_int($expiry) || $expiry < 1) {
                        return false;
                    }
                    if ($expiry > time()) {
                        $ledger[$entry] = $expiry;
                    }
                }
            }

            $claim = hash('sha256', implode("\0", [$instanceId, $keyId, $nonce]));
            if (isset($ledger[$claim])) {
                return false;
            }
            $ledger[$claim] = time() + $ttlSeconds;

            $temporary = @tempnam($directory, '.nonce-ledger-');
            if (!is_string($temporary)) {
                return false;
            }
            $handle = @fopen($temporary, 'wb');
            if ($handle === false) {
                return false;
            }
            try {
                if (!@chmod($temporary, 0600)) {
                    return false;
                }
                $json = json_encode($ledger, JSON_THROW_ON_ERROR);
                $written = 0;
                $length = strlen($json);
                while ($written < $length) {
                    $count = fwrite($handle, substr($json, $written));
                    if ($count === false || $count === 0) {
                        return false;
                    }
                    $written += $count;
                }
                if (!fflush($handle)) {
                    return false;
                }
                if (function_exists('fsync') && !fsync($handle)) {
                    return false;
                }
            } finally {
                fclose($handle);
            }

            if (!@rename($temporary, $ledgerPath)) {
                return false;
            }
            $temporary = null;
            return true;
        } catch (Throwable $exception) {
            report($exception);
            return false;
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                @unlink($temporary);
            }
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
