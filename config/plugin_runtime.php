<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

return [
    // Intentionally disabled until the host has installed and hardened the
    // yvsou-plugin@.service template and the delegated-identity gateway.
    'enabled' => (bool) env('PLUGIN_RUNTIME_ENABLED', false),

    // Only explicitly provisioned IDs may be controlled by the supervisor.
    'allowed_plugins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('PLUGIN_RUNTIME_ALLOWED', ''))
    ))),

    'systemd' => [
        'unit_prefix' => 'yvsou-plugin@',
        'command_timeout' => 10,
    ],
];
