<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Atomically claims a signed-request nonce after identity and signature checks.
 *
 * The configured cache backend must be shared by every Core web worker. The
 * default file cache supports workers on one host when they share the same
 * storage filesystem. Do not use the array or database cache for plugin auth.
 * Cache failures deliberately reject the request.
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

        $store = config('plugins.auth_cache_store');
        // Never silently fall back to Laravel's default cache (often database).
        if (!is_string($store) || $store === '' || $store === 'array' || $store === 'database') {
            return false;
        }

        $key = 'plugin-request-nonce:' . hash('sha256', implode("\0", [
            $instanceId,
            $keyId,
            $nonce,
        ]));

        try {
            // Cache::add is an atomic "insert if absent" operation on supported stores.
            return Cache::store($store)->add($key, 1, $ttlSeconds);
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
    }
}
