<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

/*
 * Endpoints and per-instance mTLS material are operator-controlled deployment
 * configuration. Instances stay disabled unless every trust input is present.
 */
return [
    'instances' => [
        'eduplugin' => [
            'enabled' => (bool) env('EDUPLUGIN_ENABLED', false),
            'base_url' => env('EDUPLUGIN_BASE_URL', ''),
            'client_cert' => env('EDUPLUGIN_MTLS_CLIENT_CERT', ''),
            'client_key' => env('EDUPLUGIN_MTLS_CLIENT_KEY', ''),
            'ca_bundle' => env('EDUPLUGIN_MTLS_CA_BUNDLE', ''),
        ],
        'moneyplugin' => [
            'enabled' => (bool) env('MONEYPLUGIN_ENABLED', false),
            'base_url' => env('MONEYPLUGIN_BASE_URL', ''),
            'client_cert' => env('MONEYPLUGIN_MTLS_CLIENT_CERT', ''),
            'client_key' => env('MONEYPLUGIN_MTLS_CLIENT_KEY', ''),
            'ca_bundle' => env('MONEYPLUGIN_MTLS_CA_BUNDLE', ''),
        ],
    ],
];
