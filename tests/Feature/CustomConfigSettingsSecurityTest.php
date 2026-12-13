<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Admin\CustomConfigSettingsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class CustomConfigSettingsSecurityTest extends TestCase
{
    #[Test]
    public function unsupported_locale_cannot_be_used_to_construct_a_language_file_path(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        app()->setLocale('../../config');

        $this->expectException(HttpException::class);
        app(CustomConfigSettingsController::class)->edit();
    }
}
