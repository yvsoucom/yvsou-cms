<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

final class PluginShortcodeManagerTest extends ServiceContractTestCase
{
    protected function serviceClass(): string
    {
        return \App\Services\PluginShortcodeManager::class;
    }
}
