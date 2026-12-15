<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\AppLayout;
use Tests\TestCase;

final class AppLayoutTest extends TestCase
{
    public function test_it_renders_the_authenticated_application_layout(): void
    {
        self::assertSame('layouts.app', (new AppLayout())->render()->getName());
    }
}
