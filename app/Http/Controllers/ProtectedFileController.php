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

use Illuminate\Http\Request;
use App\Services\AttachmentAccessService;
class ProtectedFileController extends Controller
{
    public function show(string $filename, Request $request)
    {
        // Treat the route value as a relative path beneath private storage only.
        if (
            $filename === ''
            || str_starts_with($filename, '/')
            || str_contains($filename, '\\')
            || str_contains($filename, "\0")
            || in_array('..', explode('/', $filename), true)
            || in_array('.', explode('/', $filename), true)
        ) {
            abort(404);
        }

        $privateRoot = realpath(storage_path('app/private'));
        $path = $privateRoot === false
            ? false
            : realpath($privateRoot . DIRECTORY_SEPARATOR . $filename);

        if (
            $privateRoot === false
            || $path === false
            || !str_starts_with($path, $privateRoot . DIRECTORY_SEPARATOR)
            || !is_file($path)
        ) {
            abort(404);
        }

        $groupId = trim((string) $request->query('groupid', '0'));
        $postId = (string) $request->query('pid', '0');
        if ($groupId === '' || strlen($groupId) > 600 || !ctype_digit($postId)) {
            abort(404);
        }

        if (!app(AttachmentAccessService::class)->canAccess(auth()->user(), $filename, $groupId, $postId)) {
            abort(404);
        }

        return response()->file($path);
    }
}
