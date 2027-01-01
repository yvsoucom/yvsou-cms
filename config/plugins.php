<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

$decode = static function (string $value): array {
    if (trim($value) === '') return [];
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
};

return [
    // Static routing only: no database instance registry or lifecycle state.
    'services' => $decode((string) env('PLUGIN_SERVICES_JSON', '{}')),
    // Legacy credentials are retained for configuration compatibility only.
    // The Core introspection endpoint rejects them until public-key auth is active.
    'credentials' => $decode((string) env('PLUGIN_CREDENTIALS_JSON', '{}')),
    // File cache is the default: plugin registration and replay protection do not use a DB.
    // For multiple Core hosts, configure a shared atomic non-database cache explicitly.
    'auth_cache_store' => env('PLUGIN_AUTH_CACHE_STORE', 'file'),
    // Base64url-encoded Ed25519 64-byte secret key; provision out-of-band, never commit it.
    'registration_path' => env('PLUGIN_REGISTRATION_PATH', storage_path('app/private/plugin-registrations')),
    'core_signing_secret_key' => env('PLUGIN_CORE_SIGNING_SECRET_KEY'),
    'health_path' => '/api/v1/health',
    'shortcode_path' => '/api/v1/core/shortcodes/render',
    'filter_path' => '/api/v1/core/filters/apply',
    'connect_timeout' => 2,
    'timeout' => 4,
    'health_cache_seconds' => 30,
];
