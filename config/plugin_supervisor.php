<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

return [
    'socket_path' => env('PLUGIN_SUPERVISOR_SOCKET_PATH'),
    'socket_owner_uid' => (int) env('PLUGIN_SUPERVISOR_SOCKET_OWNER_UID', 0),
    'socket_group_gid' => env('PLUGIN_SUPERVISOR_SOCKET_GROUP_GID') !== null
        ? (int) env('PLUGIN_SUPERVISOR_SOCKET_GROUP_GID')
        : null,
    'transport_enabled' => (bool) env('PLUGIN_SUPERVISOR_TRANSPORT_ENABLED', false),
    /*
    |--------------------------------------------------------------------------
    | Supervisor signing-key file
    |--------------------------------------------------------------------------
    |
    | This must be an absolute path to an administrator-managed JSON file
    | outside the application tree. The file contains public Ed25519 keys only.
    | No key is trusted unless explicitly provisioned by the host administrator.
    |
    */
    'signing_keys_file' => env('PLUGIN_SUPERVISOR_SIGNING_KEYS_FILE'),

    // Separate administrator-pinned X25519 public keys used only for credential envelopes.
    'credential_keys_file' => env('PLUGIN_SUPERVISOR_CREDENTIAL_KEYS_FILE'),
    'credential_key_id' => env('PLUGIN_SUPERVISOR_CREDENTIAL_KEY_ID'),

    /*
    | Runtime-owned SQLite storage
    |
    | This absolute directory is provisioned outside the application tree by
    | the host administrator. The supervisor creates per-plugin directories
    | beneath it and assigns ownership to the matching isolated runtime UID.
    | Core only validates and stores the resulting path; it never creates,
    | opens, or changes permissions on plugin database files or directories.
    */
    'sqlite_root' => env('PLUGIN_RUNTIME_SQLITE_ROOT'),
    // Must match the administrator-owned key file and its parent directory.
    'trusted_owner_uid' => env('PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID'),
];
