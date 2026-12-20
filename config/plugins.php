<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

/*
 * Plugin endpoints are provisioned by Core operators, never accepted from
 * shortcode content, request parameters, or plugin responses.
 */
return [
    'instances' => [
        // Example:
        // 'eduplugin' => [
        //     'enabled' => env('EDUPLUGIN_ENABLED', false),
        //     'base_url' => env('EDUPLUGIN_BASE_URL', ''),
        // ],
        // 'moneyplugin' => [
        //     'enabled' => env('MONEYPLUGIN_ENABLED', false),
        //     'base_url' => env('MONEYPLUGIN_BASE_URL', ''),
        // ],
    ],
];
