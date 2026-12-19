<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Providers;

use Illuminate\\Support\\ServiceProvider;

/**
 * Plugin code is never bootstrapped in the Core PHP process.
 * Plugins integrate with Core through the authenticated REST API.
 */
final class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Deliberately empty: plugin providers belong to isolated plugin runtimes.
    }
}
