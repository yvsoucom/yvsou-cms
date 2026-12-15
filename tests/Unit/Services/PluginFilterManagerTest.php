<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\FilterManager;
use App\Services\PluginFilterManager;
use PHPUnit\Framework\TestCase;

final class PluginFilterManagerTest extends TestCase
{
    public function test_each_plugin_gets_a_stable_but_isolated_manager_instance(): void
    {
        $registry = new PluginFilterManager();

        $alpha = $registry->getManager('alpha');
        $beta = $registry->getManager('beta');

        self::assertInstanceOf(FilterManager::class, $alpha);
        self::assertSame($alpha, $registry->getManager('alpha'));
        self::assertNotSame($alpha, $beta);
    }
}
