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

namespace App\Http\Controllers\Post;

use Illuminate\Http\Request;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\DomainService;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
class FileRightsController extends Controller
{
    public function show($groupid, $pid)
    {
        $user = Auth::user();
        $post = DomainPost::findOrFail($pid);
        $this->authorizeActivePostDomain((string) $groupid, (string) $pid);

        // Your custom logic to check ownership
        if (!$user->isPaperOwner($pid)) {
            abort(403, 'Unauthorized');
        }

        $rightsArray = str_split(str_pad(substr(trim($post->rights ?? ''), 0, 5), 5, '0'));

        $rights = [
            [
                'key' => 'owner_rights',
                'label' => 'Owner',
                'index' => 0,
                'value' => $rightsArray[0],
            ],

            [
                'key' => 'own_group_rights',
                'label' => 'Own Group',
                'index' => 1,
                'value' => $rightsArray[1],
            ],
            [
                'key' => 'grant_group_rights',
                'label' => 'Grant Group',
                'index' => 2,
                'value' => $rightsArray[2],
            ],

            [
                'key' => 'grant_user_rights',
                'label' => 'Grant User',
                'index' => 3,
                'value' => $rightsArray[3],
            ],
            [
                'key' => 'any_user_rights',
                'label' => 'Any User',
                'index' => 4,
                'value' => $rightsArray[4],
            ],
        ];

        return view('post.showrights', [
            'groupid' => $groupid,
            'post' => $post,
            'rights' => $rights,
        ]);
    }

    public function update(Request $request, $pid)
    {
        $user = Auth::user();
        $post = DomainPost::findOrFail($pid);
        $validated = $request->validate([
            'groupid' => ['required', 'string'],
        ]);
        $groupid = $validated['groupid'];
        $this->authorizeActivePostDomain((string) $groupid, (string) $pid);

        if (!$user->isPaperOwner($pid)) {
            abort(403, 'Unauthorized');
        }

        $validated = $request->validate([
            'groupid' => ['required', 'string'],
            'charorder' => ['required', 'integer', 'between:0,4'],
            'mwrite' => ['sometimes', 'boolean'],
            'mread' => ['sometimes', 'boolean'],
            'mexecute' => ['sometimes', 'boolean'],
            'maudit' => ['sometimes', 'boolean'],
        ]);

        $charorder = (int) $validated['charorder'];
        $mwrite = $request->input('mwrite', 0);
        $mread = $request->input('mread', 0);
        $mexecute = $request->input('mexecute', 0);
        $maudit = $request->input('maudit', 0);

        $value = 0;
        $value += $mexecute ? 1 : 0;
        $value += $mwrite ? 2 : 0;
        $value += $mread ? 4 : 0;
        $value += $maudit ? 8 : 0;

        $rightsArray = str_split(str_pad(substr(trim($post->rights ?? ''), 0, 5), 5, '0'));
        $rightsArray[$charorder] = dechex($value);
        $post->rights = implode('', $rightsArray);
        $post->save();

        return redirect()->route('post.file-rights.show', compact('groupid', 'pid'))
            ->with('success', 'Rights updated.');
    }

    /**
     * Rights may only be edited through a real, active post/domain association.
     * A caller-supplied group ID must not be usable to edit rights in a trashed
     * domain or an unrelated domain.
     */
    private function authorizeActivePostDomain(string $groupid, string $pid): void
    {
        abort_unless(
            ctype_digit($pid)
                && DomainPostId::query()
                    ->where('postid', (int) $pid)
                    ->where('groupid', $groupid)
                    ->where('isTrash', false)
                    ->exists()
                && (new DomainService())->isActiveDomainPath($groupid),
            404
        );
    }

}
