<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\Header;
use Tests\TestCase;

final class HeaderTest extends TestCase
{
    public function test_it_renders_the_header_component_view(): void
    {
        self::assertSame('components.header', (new Header())->render()->getName());
    }
}
