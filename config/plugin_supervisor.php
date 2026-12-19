<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

return [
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
    // Must match the administrator-owned key file and its parent directory.
    'trusted_owner_uid' => env('PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID'),
];
