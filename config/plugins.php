<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

/*
 * Endpoints are operator-controlled deployment configuration. Instances stay
 * disabled unless explicitly enabled and assigned an HTTPS base URL.
 */
return [
    'instances' => [
        'eduplugin' => [
            'enabled' => (bool) env('EDUPLUGIN_ENABLED', false),
            'base_url' => env('EDUPLUGIN_BASE_URL', ''),
        ],
        'moneyplugin' => [
            'enabled' => (bool) env('MONEYPLUGIN_ENABLED', false),
            'base_url' => env('MONEYPLUGIN_BASE_URL', ''),
        ],
    ],
];
