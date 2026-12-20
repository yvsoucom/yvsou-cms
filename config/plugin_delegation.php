<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

return [
    'enabled' => (bool) env('PLUGIN_DELEGATION_ENABLED', false),
    'issuer' => env('PLUGIN_DELEGATION_ISSUER', env('APP_URL', '')),
    'active_kid' => env('PLUGIN_DELEGATION_ACTIVE_KID', ''),
    'private_key' => env('PLUGIN_DELEGATION_PRIVATE_KEY', ''),
    'public_keys' => [],
    'ttl_seconds' => (int) env('PLUGIN_DELEGATION_TTL_SECONDS', 90),
    'plugin_scopes' => [
        'eduplugin' => [],
        'moneyplugin' => [],
    ],
];
