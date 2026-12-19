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
    | web:      Complete Laravel Blade/Alpine administration interface.
    | headless: REST API plus the packaged Vue administration app in public/admin-vue/.
    | both:     Both complete administration frontends over the same Laravel backend.
    |
    */
    'deployment_mode' => $deploymentMode,
];
