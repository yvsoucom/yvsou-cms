<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

return [
    // Registration identity, credentials, and replay state are file-backed.
    // Core never owns plugin process lifecycle or health monitoring.
    'registration_path' => env('PLUGIN_REGISTRATION_PATH', storage_path('app/private/plugin-registrations')),
    'nonce_path' => env('PLUGIN_NONCE_PATH', storage_path('app/private/plugin-nonces')),
    'credential_path' => env('PLUGIN_CREDENTIAL_PATH', storage_path('app/private/plugin-credentials')),
    // Base64url-encoded Ed25519 64-byte secret key; provision out-of-band, never commit it.
    'core_signing_secret_key' => env('PLUGIN_CORE_SIGNING_SECRET_KEY'),
    'shortcode_path' => '/api/v1/core/shortcodes/render',
    'filter_path' => '/api/v1/core/filters/apply',
    'menu_path' => '/api/v1/core/menu/tree',
    'action_path' => '/api/v1/core/actions/execute',
    'connect_timeout' => 2,
    'timeout' => 4,
];
