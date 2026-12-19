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

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\DomainService;

class CommentRightsController extends Controller
{
    public function edit($groupid, $pid)
    {
        $user = Auth::user();
        $post = DomainPost::findOrFail($pid);
        $this->authorizeActivePostDomain((string) $groupid, (string) $pid);

        if (!$user->isPaperOwner($pid)) {
            abort(403, 'Unauthorized');
        }
        $rightsArray = str_split(str_pad(substr(trim($post->comment_rights ?? ''), 0, 5), 5, '0'));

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



        return view('comment.permissionsedit', [
            'groupid' => $groupid,
            'post' => $post,
            'rights' => $rights,
        ]);
    }

    public function update(Request $request, $pid)
    {
        $validated = $request->validate([
            'groupid' => ['required', 'string', 'max:600'],
            'charorder' => ['required', 'integer', 'between:0,4'],
            'mwrite' => ['sometimes', 'boolean'],
            'mread' => ['sometimes', 'boolean'],
            'mexecute' => ['sometimes', 'boolean'],
            'maudit' => ['sometimes', 'boolean'],
        ]);

        $groupid = $validated['groupid'];
        $this->authorizeActivePostDomain((string) $groupid, (string) $pid);

        $user = Auth::user();
        if (!$user || !$user->isPaperOwner($pid)) {
            abort(403, 'Unauthorized');
        }

        $post = DomainPost::findOrFail($pid);
        $charorder = (int) $validated['charorder'];
        $mwrite = $validated['mwrite'] ?? false;
        $mread = $validated['mread'] ?? false;
        $mexecute = $validated['mexecute'] ?? false;
        $maudit = $validated['maudit'] ?? false;

        $value = 0;
        $value += $mexecute ? 1 : 0;
        $value += $mwrite ? 2 : 0;
        $value += $mread ? 4 : 0;
        $value += $maudit ? 8 : 0;

        $rightsArray = str_split(str_pad(substr(trim($post->comment_rights ?? ''), 0, 5), 5, '0'));
        $rightsArray[$charorder] = dechex($value);
        $post->comment_rights = implode('', $rightsArray);
        $post->save();

        return redirect()->route('post.comment-rights.show', compact('groupid', 'pid'))
            ->with('success', 'Rights updated.');
    }

    private function authorizeActivePostDomain(string $groupId, string $postId): void
    {
        abort_unless(
            ctype_digit($postId)
                && DomainPostId::query()
                    ->where('postid', (int) $postId)
                    ->where('groupid', $groupId)
                    ->where('isTrash', false)
                    ->exists()
                && app(DomainService::class)->isActiveDomainPath($groupId),
            404
        );
    }
}
