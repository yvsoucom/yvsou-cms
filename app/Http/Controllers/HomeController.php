<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary  
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace App\Http\Controllers;
use App\Services\LocaleService;


class HomeController extends Controller
{
    protected function getPageContent($key)
    {
        $lang = (new LocaleService())->getcurlangcode();
        $supportedLocales = config('yvsou_config.LANGUAGESET', []);

        if (
            !is_array($supportedLocales)
            || !in_array($lang, $supportedLocales, true)
            || preg_match('/\\A[a-z]{2}(?:-[A-Za-z0-9]{2,8})?\\z/D', $lang) !== 1
        ) {
            return 'Content not found.';
        }

        $root = realpath(resource_path('lang'));
        $directory = realpath(resource_path('lang/' . $lang));

        if (
            $root === false
            || $directory === false
            || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)
        ) {
            return 'Content not found.';
        }

        $file = $directory . DIRECTORY_SEPARATOR . 'pages.php';
        if (is_link($file)) {
            return 'Content not found.';
        }

        $realFile = realpath($file);
        if (
            $realFile !== false
            && !str_starts_with($realFile, $directory . DIRECTORY_SEPARATOR)
        ) {
            return 'Content not found.';
        }

        $pages = $realFile !== false ? include $realFile : [];

        return is_array($pages) ? ($pages[$key] ?? 'Content not found.') : 'Content not found.';
    }

    public function home()
    {
        return view('home'); // or domainview.index if needed
    }

    public function about()
    {
        return view('page.about', [
            'aboutText' => $this->getPageContent('about'),
        ]);
    }

    public function contact()
    {
        return view('page.contact', [
            'aboutText' => $this->getPageContent('contact'),
        ]);
    }

    public function profile()
    {
        return view('page.profile', [
            'aboutText' => $this->getPageContent('profile'),
        ]);
    }

    public function terms()
    {
        return view('page.terms', [
            'aboutText' => $this->getPageContent('terms'),
        ]);
    }

    public function privacy()
    {
        return view('page.privacy', [
            'aboutText' => $this->getPageContent('privacy'),
        ]);
    }
}

