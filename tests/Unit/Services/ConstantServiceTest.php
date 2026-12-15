<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ConstantService;
use PHPUnit\Framework\TestCase;

final class ConstantServiceTest extends TestCase
{
    public function test_supported_language_codes_map_to_stable_numeric_ids_and_native_names(): void
    {
        self::assertSame(30, ConstantService::LANGUAGE_CONFIG['en']['id']);
        self::assertSame('English', ConstantService::LANGUAGE_CONFIG['en']['native']);
        self::assertSame(1, ConstantService::LANGUAGE_CONFIG['zh']['id']);
        self::assertSame('简体中文', ConstantService::LANGUAGE_CONFIG['zh']['native']);
        self::assertContains('en', ConstantService::SUPPORTEDLOCALES);
    }
}
