<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

final class SupervisorSigningKeyStore
{
    /**
     * Resolve only administrator-provisioned public keys from a protected file.
     * Expected JSON shape: {"key-id":"base64url-encoded-32-byte-ed25519-public-key"}.
     */
    public function find(string $keyId): ?string
    {
        if (!extension_loaded('sodium') || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}\z/D', $keyId) !== 1) {
            return null;
        }

        $path = config('plugin_supervisor.signing_keys_file');

        if (!is_string($path) || $path === '' || !str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return null;
        }

        clearstatcache(true, $path);

        $realPath = realpath($path);
        $realDirectory = $realPath === false ? false : realpath(dirname($realPath));
        $applicationRoot = realpath(base_path());
        $trustedOwnerUid = config('plugin_supervisor.trusted_owner_uid');
        $trustedOwnerUid = is_int($trustedOwnerUid) ? $trustedOwnerUid
            : (is_string($trustedOwnerUid) && ctype_digit($trustedOwnerUid) ? (int) $trustedOwnerUid : null);

        if ($realPath === false || $realDirectory === false || $applicationRoot === false
            || $trustedOwnerUid === null || $trustedOwnerUid < 0
            || $this->hasSymlinkComponent($path)
            || !is_file($realPath) || !is_readable($realPath)
            || str_starts_with($realPath, rtrim($applicationRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || fileowner($realPath) !== $trustedOwnerUid
            || fileowner($realDirectory) !== $trustedOwnerUid) {
            return null;
        }

        $permissions = fileperms($realPath);
        $directoryPermissions = fileperms($realDirectory);
        if ($permissions === false || ($permissions & 0022) !== 0
            || $directoryPermissions === false || ($directoryPermissions & 0022) !== 0) {
            return null;
        }

        $contents = file_get_contents($realPath);
        if (!is_string($contents) || strlen($contents) > 16384) {
            return null;
        }

        try {
            $keys = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($keys) || array_is_list($keys) || !array_key_exists($keyId, $keys)
            || !is_string($keys[$keyId])) {
            return null;
        }

        $encoded = $keys[$keyId];
        if (preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $encoded) !== 1) {
            return null;
        }

        $publicKey = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '=') !== $encoded) {
            return null;
        }

        return $publicKey;
    }

    private function hasSymlinkComponent(string $absolutePath): bool
    {
        $current = DIRECTORY_SEPARATOR;

        foreach (array_filter(explode(DIRECTORY_SEPARATOR, trim($absolutePath, DIRECTORY_SEPARATOR)), 'strlen') as $component) {
            $current = rtrim($current, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $component;
            if (is_link($current)) {
                return true;
            }
        }

        return false;
    }
}
