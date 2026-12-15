<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\Footer;
use Tests\TestCase;

final class FooterTest extends TestCase
{
    public function test_it_renders_the_footer_component_view(): void
    {
        self::assertSame('components.footer', (new Footer())->render()->getName());
    }
}
