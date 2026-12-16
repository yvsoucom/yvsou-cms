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
        app()->setLocale('fr');

        $this->expectException(HttpException::class);
        app(CustomConfigSettingsController::class)->edit();
    }
    #[Test]
    public function symlinked_locale_content_file_cannot_escape_the_language_directory(): void
    {
        $locale = 'zz-' . strtoupper(bin2hex(random_bytes(4)));
        $localeDirectory = resource_path('lang/' . $locale);
        $outsideFile = tempnam(sys_get_temp_dir(), 'yvsou-pages-');

        self::assertNotFalse($outsideFile);
        self::assertTrue(mkdir($localeDirectory, 0777, true));

        try {
            file_put_contents($outsideFile, "<?php return ['about' => 'outside'];");
            self::assertTrue(symlink($outsideFile, $localeDirectory . DIRECTORY_SEPARATOR . 'pages.php'));

            config(['yvsou_config.LANGUAGESET' => [$locale]]);
            app()->setLocale($locale);

            $this->expectException(HttpException::class);
            app(CustomConfigSettingsController::class)->edit();
        } finally {
            @unlink($localeDirectory . DIRECTORY_SEPARATOR . 'pages.php');
            @rmdir($localeDirectory);
            @unlink($outsideFile);
        }
    }
}
