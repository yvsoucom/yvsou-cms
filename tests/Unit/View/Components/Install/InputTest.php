<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components\Install;

use App\View\Components\Install\Input;
use Tests\TestCase;

final class InputTest extends TestCase
{
    public function test_it_renders_the_installer_input_component_view(): void
    {
        self::assertSame('components.install.input', (new Input())->render()->getName());
    }
}
