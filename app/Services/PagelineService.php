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

namespace App\Services;
use App\Models\DomainPostId;
use App\Models\DomainManager;
use App\Models\DomainPost;
use Illuminate\Support\Carbon;
use App\Services\LocaleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
class PagelineService
{

    public function showNewPosts(): array
    {
        $results = $this->getPagelines();
        $headlines = [];
        foreach ($results as $row) {
            $postId = $row->postid;
            $groupId = trim($row->groupid);
            $title = (new PostService())->getPostTitle($postId); // Implement this in Laravel
            if (trim($title) === '') {
                continue;
            }
            $post = DomainPost::query()->find((int) $postId);
            if ($post !== null && app(PostAccessService::class)->canReadInDomain(Auth::user(), $post, $groupId)) {
                //   if ((new RightsService())->checkRightPermission($groupId, 'SHOWDIR')) {
                $url = route('post.index', ['groupid' => $groupId, 'pid' => $postId]);
                $headlines[] = ['url' => $url, 'title' => $title];
            }
        }
        return $headlines;
    }


    function getPagelines()
    {
        $langid = (new LocaleService())->getcurlang();
        $slen = ConstantService::$slen;

        $postsQuery = DB::table('domain_post_ids')
            ->select('postid', 'lang', 'groupid')
            ->where('isTrash', 0)
            ->where('lang', $langid);

        // Apply index hint only for MySQL
        if (DB::getDriverName() === 'mysql') {
            $postsQuery->useIndex('gDate');
        }

        return $postsQuery
            ->orderByDesc('gDate')
            ->limit($slen)
            ->get();
    }


    public function showNewDirs(): array
    {

        $counts = 15;

        $items = DomainManager::where('bTrash', 0)
            ->orderByDesc('cDate')
            ->limit($counts)
            ->get(['domainid'])
            ->reverse();

        $dirlines = [];
        $access = app(PostAccessService::class);
        $domainService = new DomainService();

        foreach ($items as $item) {
            $domainId = $item['domainid'];
            if (trim($domainId) == "")
                continue;

            if ($access->canAccessDomainRight(Auth::user(), (string) $domainId, 'SHOWDIR')) {

                $url = route('post.postview', ['groupid' => urlencode($domainId)]);
                // dd($url);
                //  $url = route('post.postview', ['groupid' => "1"]);
                $title = $domainService->get_jointitle_by_uniqid($domainId);

                $dirlines[] = [
                    'url' => $url,
                    'title' => $title
                ];
            }
        }
        //  dd($dirlines);
        return $dirlines;
    }


}

