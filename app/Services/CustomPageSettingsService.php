<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;

/**
 * Shared locale-specific static page settings for Blade and Headless API.
 */
final class CustomPageSettingsService
{
    /**
     * @return array{locale: string, pages: array<string, mixed>}
     */
    public function read(): array
    {
        $file = $this->pagesFile();
        $pages = File::exists($file) ? include $file : [];

        return [
            'locale' => (new LocaleService())->getcurlangcode(),
            'pages' => is_array($pages) ? $pages : [],
        ];
    }

    /**
     * @param array{about: string, contact: string, terms: string, privacy: string} $validated
     * @return array{locale: string, pages: array<string, mixed>}
     */
    public function update(array $validated): array
    {
        $file = $this->pagesFile();
        $php = "<?php\n\nreturn " . var_export($validated, true) . ";\n";

        abort_unless(file_put_contents($file, $php, LOCK_EX) !== false, 500);

        return $this->read();
    }

    private function pagesFile(): string
    {
        $locale = (new LocaleService())->getcurlangcode();
        $supported = config('yvsou_config.LANGUAGESET', ['en']);

        abort_unless(
            is_array($supported)
                && in_array($locale, $supported, true)
                && preg_match('/\A[a-z]{2}(?:-[A-Za-z0-9]{2,8})?\z/D', $locale) === 1,
            404
        );

        $root = realpath(resource_path('lang'));
        $directory = realpath(resource_path('lang/' . $locale));

        abort_unless(
            $root !== false
                && $directory !== false
                && str_starts_with($directory, $root . DIRECTORY_SEPARATOR)
                && File::isDirectory($directory),
            404
        );

        $file = $directory . DIRECTORY_SEPARATOR . 'pages.php';
        abort_if(is_link($file), 404);

        $realFile = realpath($file);
        abort_unless(
            $realFile === false
                || str_starts_with($realFile, $directory . DIRECTORY_SEPARATOR),
            404
        );

        return $file;
    }
}
