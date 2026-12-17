<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

$deploymentMode = env('CMS_DEPLOYMENT_MODE', 'both');

if (!in_array($deploymentMode, ['web', 'headless', 'both'], true)) {
    $deploymentMode = 'both';
}

return [
    /*
    |--------------------------------------------------------------------------
    | CMS Deployment Mode
    |--------------------------------------------------------------------------
    |
    | web:      Laravel-rendered CMS interface only.
    | headless: REST API only; installer and health endpoints remain available.
    | both:     Laravel-rendered interface and REST API.
    |
    */
    'deployment_mode' => $deploymentMode,
];
