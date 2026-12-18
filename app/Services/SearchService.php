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
use Illuminate\Support\Carbon;
use App\Services\LocaleService;
use App\Models\DomainPost;
use App\Services\PostAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
class SearchService
{
    public function getKeywordPosts($keyword): array
    {
        $langid = (new LocaleService())->getcurlang();
        $results = $this->getpostfromkeys($keyword);
        $postlines = [];
        $access = app(PostAccessService::class);
        $access = app(PostAccessService::class);
        foreach ($results as $item) {
            $postsQuery = DB::table('domain_post_ids')
                ->select('postid', 'lang', 'groupid')
                ->where('isTrash', 0)
                ->where('postid', $item->id)
                ->where('lang', $langid)
                ->get();
            foreach ($postsQuery as $row) {
                $postId = $row->postid;
                $groupId = trim($row->groupid);
                $title = (new PostService())->getPostTitle($postId);
                if (trim($title) === '') {
                    continue;
                }
                $post = DomainPost::query()->find((int) $postId);
                if ($post !== null && $access->canReadInDomain(Auth::user(), $post, $groupId)) {
                    $url = route('post.index', ['groupid' => $groupId, 'pid' => $postId]);
                    $postlines[] = ['url' => $url, 'title' => $title, 'groupid' => $groupId, 'postid' => $postId];
                }
            }
        }
        return $postlines;
    }

    public function getMyKeywordPosts($keyword): array
    {
        $langid = (new LocaleService())->getcurlang();
        $results = $this->getmypostfromkeys($keyword);
        $postlines = [];
        foreach ($results as $item) {
            $postsQuery = DB::table('domain_post_ids')
                ->select('postid', 'lang', 'groupid')
                ->where('isTrash', 0)
                ->where('postid', $item->id)
                ->where('lang', $langid)
                ->get();
            foreach ($postsQuery as $row) {
                $postId = $row->postid;
                $groupId = trim($row->groupid);
                $title = (new PostService())->getPostTitle($postId);
                if (trim($title) === '') {
                    continue;
                }
                $post = DomainPost::query()->find((int) $postId);\n                if ($post !== null && $access->canReadInDomain(Auth::user(), $post, $groupId)) {
                    $url = route('post.index', ['groupid' => $groupId, 'pid' => $postId]);
                    $postlines[] = ['url' => $url, 'title' => $title, 'groupid' => $groupId, 'postid' => $postId];
                }
            }
        }
        return $postlines;
    }

    function getpostfromkeys($likeitem)
    {

        $query = DB::table('domain_posts')
            ->where(function ($q) use ($likeitem) {
                $q->where('post_title', 'like', "%{$likeitem}%")
                    ->orWhere('post_content', 'like', "%{$likeitem}%");
            })->limit(200)->get();

        return $query;
    }

    function getmypostfromkeys($likeitem)
    {
        $currentUserId = Auth::id();
        $query = DB::table('domain_posts')
            ->where('post_author', $currentUserId)
            ->where(function ($q) use ($likeitem) {
                $q->where('post_title', 'like', "%{$likeitem}%")
                    ->orWhere('post_content', 'like', "%{$likeitem}%");
            })->limit(200)->get();

        return $query;
    }

    public function getDomainIdsFromDirkey($likeitem, $lang)
    {
        $domainName = str_replace(' ', '', strtoupper(trim($likeitem)));

        // Search translated titles for the active browser language first.
        $translationIds = DB::table('domain_trees')
            ->where('lang', $lang)
            ->whereRaw("REPLACE(UPPER(TRIM(domain_dict_name)), ' ', '') LIKE ?", ["%{$domainName}%"])
            ->orderBy('id')
            ->limit(200)
            ->pluck('id');

        // Original titles are a fallback, not an additional search source.
        // Fall back only when the translated-title search returns no matches.
        if ($translationIds->isNotEmpty()) {
            return $translationIds
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        return DB::table('domain_dicts')
            ->whereRaw("REPLACE(UPPER(TRIM(title)), ' ', '') LIKE ?", ["%{$domainName}%"])
            ->orderBy('id')
            ->limit(200)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function getKeywordDirs($keyword): array
    {
        $langid = (new LocaleService())->getcurlang();
        $results = $this->getDomainIdsFromDirkey($keyword, $langid);
        logger("getKeywordDirs", $results);
        $dirlines = [];
        $access = app(PostAccessService::class);
        $domainService = new DomainService();
        foreach ($results as $dictid) {
            $likestringtmp = '%.' . $dictid . '.%';
            $likestringtmp2 = '%.' . $dictid; // for cases ending in domainid
            $items = DomainManager::where('bTrash', 0)
                ->where(function ($query) use ($likestringtmp, $likestringtmp2) {
                    $query->whereRaw('TRIM(domainid) LIKE ?', [$likestringtmp])
                        ->orWhereRaw('TRIM(domainid) LIKE ?', [$likestringtmp2]);
                })
                ->get(['domainid']);
            foreach ($items as $item) {
                $domainId = $item['domainid'];
                $domainId = trim((string) $domainId);
                if ($domainId === '' || !$domainService->isActiveDomainPath($domainId)) {
                    continue;
                }
                if ($access->canAccessDomainRight(Auth::user(), $domainId, 'SHOWDIR')) {
                    $url = route('post.postview', ['groupid' => urlencode($domainId)]);
                    $title = $domainService->get_jointitle_by_uniqid($domainId);
                    $dirlines[] = [
                        'url' => $url,
                        'title' => $title
                    ];
                }
            }
        }
        //  dd($dirlines);
        return $dirlines;
    }

    public function getMyALLDirs(): array
    {
        $dirlines = [];
        $domainService = new DomainService();

        $currentUserId = Auth::id();

        $items = DomainManager::where('userid', $currentUserId)
            ->where('bTrash', false)
            ->limit(200)
            ->get(['domainid']);
        foreach ($items as $item) {
            $domainId = trim((string) $item['domainid']);
            if ($domainId === '' || !$domainService->isActiveDomainPath($domainId)) {
                continue;
            }
            $url = route('post.postview', ['groupid' => urlencode($domainId)]);
            $title = $domainService->get_jointitle_by_uniqid($domainId);
            $dirlines[] = [
                'url' => $url,
                'title' => $title
            ];

        }
        //  dd($dirlines);
        return $dirlines;
    }

    public function getMyALLGroups(): array
    {
        $dirlines = [];
        $domainService = new DomainService();
        $currentUserId = Auth::id();
        $items = DB::table('domain_names')
            ->where('userid', $currentUserId)
            ->where('checked', 0)
            ->pluck('domainid');
        foreach ($items as $domainId) {
            $domainId = trim((string) $domainId);
            if ($domainId === '' || !$domainService->isActiveDomainPath($domainId)) {
                continue;
            }
            $url = route('post.postview', ['groupid' => urlencode($domainId)]);
            $title = $domainService->get_jointitle_by_uniqid($domainId);
            $dirlines[] = [
                'url' => $url,
                'title' => $title
            ];

        }
        //  dd($dirlines);
        return $dirlines;
    }

}
