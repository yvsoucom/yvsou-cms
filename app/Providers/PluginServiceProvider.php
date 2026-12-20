<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\\Providers;

use Illuminate\\Support\\ServiceProvider;

/**
 * Plugin code is never bootstrapped inside the Core PHP process.
 *
 * Installed plugins are independent services. Core discovers only trusted
 * instance metadata and communicates with them through the REST gateway.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Deliberately do not scan plugin directories or require plugin PHP files.
    }
}
