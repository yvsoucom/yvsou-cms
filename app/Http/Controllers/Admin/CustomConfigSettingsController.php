<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LocaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

final class CustomConfigSettingsController extends Controller
{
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

        // Never include or overwrite a locale file that redirects outside the
        // configured language directory through a symbolic link.
        abort_if(is_link($file), 404);

        $realFile = realpath($file);
        abort_unless(
            $realFile === false
                || str_starts_with($realFile, $directory . DIRECTORY_SEPARATOR),
            404
        );

        return $file;
    }

    public function edit()
    {
        $file = $this->pagesFile();
        $pages = File::exists($file) ? include $file : [];

        return view('admin.customconfig.edit', [
            'locale' => (new LocaleService())->getcurlangcode(),
            'pages' => is_array($pages) ? $pages : [],
        ]);
    }

    public function update(Request $request)
    {
        $file = $this->pagesFile();
        $validated = $request->validate([
            'about' => ['required', 'string', 'max:50000'],
            'contact' => ['required', 'string', 'max:50000'],
            'terms' => ['required', 'string', 'max:50000'],
            'privacy' => ['required', 'string', 'max:50000'],
        ]);

        $php = "<?php\n\nreturn " . var_export($validated, true) . ";\n";
        abort_unless(file_put_contents($file, $php, LOCK_EX) !== false, 500);

        return redirect()->back()->with('success', 'Updated content for the current locale.');
    }
}
