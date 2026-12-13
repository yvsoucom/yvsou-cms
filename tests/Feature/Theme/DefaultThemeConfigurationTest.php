<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Theme;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class DefaultThemeConfigurationTest extends TestCase
{
    public function test_fresh_install_uses_the_packaged_default_theme(): void
    {
        self::assertSame('DefaultTheme', config('theme.active'));
        self::assertTrue(File::isDirectory(base_path('plugins/DefaultTheme/views')));
        self::assertTrue(File::exists(base_path('plugins/DefaultTheme/enabled.flag')));
    }
}
