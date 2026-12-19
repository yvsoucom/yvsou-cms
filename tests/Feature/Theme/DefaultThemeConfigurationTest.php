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
    public function test_default_presentation_is_owned_by_core_resources(): void
    {
        self::assertTrue(File::exists(resource_path('views/layouts/app.blade.php')));
        self::assertTrue(File::exists(resource_path('views/home.blade.php')));
        self::assertFalse(class_exists(\App\Theme\ThemeServiceProvider::class));
        self::assertNull(config('theme.active'));
    }
}
