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

use App\Models\DomainTree;
use App\Models\DomainTreeChildId;
use App\Models\DomainDict;
use Illuminate\Support\Facades\DB;

class DomainService
{

    /**
     * The requested primary domain must be active. Any ancestor represented by
     * an explicit domain_tree_child_ids relationship must also be active.
     */
    public function isActiveDomainPath(string $groupId): bool
    {
        $groupId = trim($groupId);
        if ($groupId === '' || str_starts_with($groupId, '.') || str_ends_with($groupId, '.')
            || str_contains($groupId, '..')) {
            return false;
        }

        $segments = array_map('trim', explode('.', $groupId));
        if (in_array('', $segments, true)) {
            return false;
        }

        // The requested node itself must exist and be active.
        if (!DB::table('domain_managers')
            ->whereRaw('TRIM(domainid) = ?', [$groupId])
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->exists()) {
            return false;
        }

        // Follow the explicit hierarchy table when it records parent links.
        // This avoids treating dots in legacy domain identifiers as proof that
        // every textual prefix is itself a separately registered domain.
        $parentId = '';
        foreach ($segments as $segment) {
            if ($parentId !== '') {
                $hasParentLink = DomainTreeChildId::query()
                    ->where('domainid', $parentId)
                    ->where('child_id', $segment)
                    ->exists();

                if ($hasParentLink && !DB::table('domain_managers')
                    ->whereRaw('TRIM(domainid) = ?', [$parentId])
                    ->where('m_type', 'c')
                    ->where('bTrash', false)
                    ->exists()) {
                    return false;
                }
            }

            $parentId = $parentId === '' ? $segment : $parentId . '.' . $segment;
        }

        return true;
    }

    /**
     * Trash only the selected domain. Child domains are independent records
     * and deliberately retain their current trash state.
     */
    public function trashDomain(string $groupId): bool
    {
        return DB::table('domain_managers')
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->update(['bTrash' => true]) === 1;
    }

    /**
     * Restore only the selected domain; descendants are not modified.
     */
    public function restoreDomain(string $groupId): bool
    {
        return DB::table('domain_managers')
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', true)
            ->update(['bTrash' => false]) === 1;
    }

    /**
     * Check every descendant reachable through explicit hierarchy links.
     * Missing child records are treated as unsafe for parent deletion.
     */
    public function allDescendantsAreTrashed(string $groupId): bool
    {
        $visited = [];
        $check = function (string $parentId) use (&$check, &$visited): bool {
            if (isset($visited[$parentId])) {
                return true;
            }
            $visited[$parentId] = true;

            $childIds = DB::table('domain_tree_child_ids')
                ->where('domainid', $parentId)
                ->pluck('child_id');

            foreach ($childIds as $childId) {
                $childDomainId = $parentId . '.' . trim((string) $childId);
                $child = DB::table('domain_managers')
                    ->where('domainid', $childDomainId)
                    ->where('m_type', 'c')
                    ->first(['bTrash']);

                if ($child === null || !(bool) $child->bTrash) {
                    return false;
                }

                if (!$check($childDomainId)) {
                    return false;
                }
            }

            return true;
        };

        return $check($groupId);
    }


    /**
     * Permanently delete a trashed domain and its complete descendant subtree.
     *
     * Every node is validated before any cleanup starts. The operation is
     * transactional so a failed cleanup cannot leave a partially deleted tree.
     * Shared posts are retained while another domain association still exists.
     */
    public function permanentlyDeleteDomain(string $groupId): bool
    {
        return DB::transaction(function () use ($groupId): bool {
            $domainIds = [];
            $visited = [];
            $visiting = [];

            $collect = function (string $domainId) use (&$collect, &$domainIds, &$visited, &$visiting): bool {
                if (isset($visiting[$domainId])) {
                    return false;
                }
                if (isset($visited[$domainId])) {
                    return true;
                }

                $domain = DB::table('domain_managers')
                    ->where('domainid', $domainId)
                    ->where('m_type', 'c')
                    ->lockForUpdate()
                    ->first(['bTrash']);

                if ($domain === null || !(bool) $domain->bTrash) {
                    return false;
                }

                $visiting[$domainId] = true;
                $visited[$domainId] = true;
                $domainIds[] = $domainId;

                $childIds = DB::table('domain_tree_child_ids')
                    ->where('domainid', $domainId)
                    ->orderBy('id')
                    ->pluck('child_id');

                foreach ($childIds as $childId) {
                    $childId = trim((string) $childId);
                    if ($childId === '' || !$collect($domainId . '.' . $childId)) {
                        return false;
                    }
                }

                unset($visiting[$domainId]);
                return true;
            };

            // Validate the selected domain and every direct/indirect descendant
            // before deleting any row. Missing children and active descendants
            // make the whole operation fail safely.
            if (!$collect($groupId)) {
                return false;
            }

            $dictionaryIds = array_values(array_unique(array_filter(
                array_map(
                    static fn (string $domainId): string => (string) basename(str_replace('.', '/', $domainId)),
                    $domainIds
                ),
                static fn (string $id): bool => ctype_digit($id)
            )));

            $postIds = DB::table('domain_post_ids')
                ->whereIn('groupid', $domainIds)
                ->distinct()
                ->pluck('postid')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Remove only associations belonging to this subtree.
            DB::table('domain_post_ids')->whereIn('groupid', $domainIds)->delete();

            // A post is owned by the post store, not by one domain association.
            // Remove its content/history only when no domain still references it.
            if ($postIds !== []) {
                $orphanPostIds = DB::table('domain_posts')
                    ->whereIn('id', $postIds)
                    ->whereNotIn('id', DB::table('domain_post_ids')->select('postid'))
                    ->pluck('id')
                    ->all();

                if ($orphanPostIds !== []) {
                    DB::table('domain_comments')->whereIn('postid', $orphanPostIds)->delete();
                    DB::table('post_reversions')->whereIn('postid', $orphanPostIds)->delete();
                    DB::table('domain_posts')->whereIn('id', $orphanPostIds)->delete();
                }
            }

            // Remove domain-scoped memberships, grants, permissions, and state.
            DB::table('domain_names')->whereIn('domainid', $domainIds)->delete();
            DB::table('domain_grant_users')->whereIn('domainid', $domainIds)->delete();
            DB::table('domain_grant_groups')->where(function ($query) use ($domainIds): void {
                $query->whereIn('domainid', $domainIds)
                    ->orWhereIn('grant_domain', $domainIds);
            })->delete();
            DB::table('domain_right_managers')->whereIn('domainid', $domainIds)->delete();
            DB::table('domain_unread_subs')->whereIn('domainid', $domainIds)->delete();
            DB::table('domain_msg_templates')->whereIn('groupid', $domainIds)->delete();
            DB::table('domain_download_zips')->whereIn('groupid', $domainIds)->delete();
            DB::table('domain_msg_centers')->whereIn('to_domainid', $domainIds)->delete();

            // Remove hierarchy links both below the subtree and the incoming
            // link from the surviving parent (when this is not a root domain).
            DB::table('domain_tree_child_ids')->where(function ($query) use ($domainIds, $dictionaryIds): void {
                $query->whereIn('domainid', $domainIds);
                if ($dictionaryIds !== []) {
                    $query->orWhereIn('child_id', $dictionaryIds);
                }
            })->delete();

            if ($dictionaryIds !== []) {
                DB::table('domain_id_manages')->whereIn('dictid', $dictionaryIds)->delete();
                DB::table('domain_trees')->whereIn('id', $dictionaryIds)->delete();
                DB::table('domain_dicts')->whereIn('id', $dictionaryIds)->delete();
            }

            DB::table('domain_managers')->whereIn('domainid', $domainIds)->delete();

            return true;
        }, 3);
    }

    public function get_children_by_groupid(string $groupId): array
    {
        $groupId = trim($groupId);
        if (!$this->isActiveDomainPath($groupId)) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', DomainTreeChildId::where('domainid', $groupId)->pluck('child_id')->toArray()),
            fn (string $childId): bool => $this->isActiveDomainPath($groupId . '.' . $childId)
        ));
    }



    function get_title_by_id(int $id, int $lang): ?string
    {

        return DomainTree::where('lang', $lang)
            ->where('id', $id)
            ->value('domain_dict_name');
    }


    function get_first_title_by_id($id)
    {
        if (!is_numeric($id)) {
            return "";
        }

        // $record = DomainTree::find($id);
        logger($id);
        $domaindict = DomainDict::find($id);
        if ($domaindict === null) {
            return "";
        }

        // Each dictionary can have one entry per language. Select a stable first
        // entry through the relation rather than relying on an undefined property.
        $record = $domaindict->entries()->orderBy('lang')->first();

        return $record ? $record->domain_dict_name : "";
    }

    function get_titledescription_by_id($id, $lang)
    {

        return DomainTree::where('lang', $lang)
            ->where('id', $id)
            ->value('description');

    }



    function get_first_titledescription_by_id($id)
    {
        if (!is_numeric($id))
            return "";

        $record = DomainTree::where('id', $id)
            ->first();


        return $record ? $record->description : "";
    }

    function get_jointitle_by_id($id)
    {
        if (!is_numeric($id))
            return "";
        $lang = (new LocaleService())->getcurlang();
        $title = trim($this->get_title_by_id($id, $lang));

        if ($title !== '')
            return $title;

        return $this->get_first_title_by_id($id);


    }



    function get_jointitledescription_by_id($id)
    {
        if (!is_numeric($id))
            return "";
        $lang = (new LocaleService())->getcurlang();
        $title = trim($this->get_titledescription_by_id($id, $lang));
        if ($title !== '')
            return $title;

        return $this->get_first_titledescription_by_id($id);
    }



    function get_jointitle_by_uniqid($groupid)
    {
        $id = $this->get_id_from_groupid($groupid);
        return $this->get_jointitle_by_id($id);

    }



    function get_joinGrouptitle_by_uniqid($groupid)
    {
        $ids = explode(".", $groupid);
        print_r($ids);
        $rtntitle = '';
        foreach ($ids as $id) {

            $rtntitle .= $this->get_jointitle_by_id($id) . '>';
        }
        return substr($rtntitle, 0, strlen($rtntitle) - 1);
    }


    function get_joinGroupLink_by_uniqid($groupid)
    {
        $ids = explode(".", $groupid);
        $rtntitle = '';
        $groupname = '';
        $lang = (new LocaleService())->getcurlang();
        $total = count($ids);
        $index = 0;
        foreach ($ids as $id) {
            $index++;
            $id = trim($id);
            if ($groupname === '')
                $groupname = $id;
            else
                $groupname .= '.' . $id;


            $rtitle = $this->get_jointitle_by_id($id);

            // Correctly call route() function
            $url = route('domainview.index', ['groupid' => $groupname]);
            $urlpostview = route('post.postview', ['groupid' => $groupname]);

            $rtntitle .= '<span style="display: inline-flex; align-items: center;">';
            $rtntitle .= '<a href="' . e($url) . '">' . e($rtitle) . '</a>';
            $rtntitle .= '<a href="' . e($urlpostview) . '">'
                . '<img src="/build/icons/app/list.svg" alt="" width="20" height="20" style="vertical-align: middle;" /></a>';
            $rtntitle .= '</span>';
            if ($index !== $total) {
                $rtntitle .= ' &gt; ';
            }

        }


        return substr($rtntitle, 0, strlen($rtntitle) - 1);
    }


    function get_joinLink_by_uniqid($groupid)
    {

        $id = trim($this->get_id_from_groupid($groupid));

        $rtitle = $this->get_jointitle_by_id($id);

        // Correctly call route() function
        $url = route('domainview.index', ['groupid' => $groupid]);
        $urlpostview = route('post.postview', ['groupid' => $groupid]);
        $rtntitle = '<div style="display: flex; align-items: center; gap: 4px;">';
        $rtntitle .= '<a href="' . e($url) . '">' . e($rtitle) . '</a>';
        $rtntitle .= '<a href="' . e($urlpostview) . '">'
            . '<img src="/build/icons/app/list.svg" alt="" class="w-5 h-3" /></a>';
        $rtntitle .= '</div>';
        return $rtntitle;
    }


    function get_joinGrouptitle_by_uniqidTwo($groupid)
    {
        $ids = explode(".", $groupid);
        $rtntitle = '';
        $icount = count($ids);
        $i = 0;
        foreach (array_reverse($ids) as $id) {
            $rtntitle = $this->get_jointitle_by_id($id) . '>' . $rtntitle;
            $i++;
            if ($i > 1) {
                if ($icount > 3)
                    $rtntitle = $this->get_jointitle_by_id($this->get_topid_from_groupid($groupid)) . '>...>' . $rtntitle;
                else if ($icount == 3)
                    $rtntitle = $this->get_jointitle_by_id($this->get_topid_from_groupid($groupid)) . '>' . $rtntitle;
                break;
            }
        }

        return substr($rtntitle, 0, strlen($rtntitle) - 1);
    }




    public function is_domain_leaf($groupId): bool
    {
        return DomainTreeChildId::where('domainid', $groupId)->count() === 0;
    }


    function get_id_from_groupid($groupid)
    {
        $ids = explode(".", $groupid);
        return end(array: $ids);
    }

    function get_topid_from_groupid($groupid)
    {
        $ids = explode(".", $groupid);
        return reset($ids);
    }



    function insertDomainTree($groupid, $titles, $descriptions)
    {
        // A new child must never be created below a trashed or inaccessible
        // parent path. Root creation remains governed by the controller's
        // explicit administrator check for groupid "0".
        abort_unless(
            (string) $groupid === '0' || $this->isActiveDomainPath((string) $groupid),
            404,
            'The parent domain is not active.'
        );

        $userid = auth()->user()->id;
        $newGroupId = $groupid;

        DB::transaction(function () use ($groupid, $titles, $descriptions, $userid) {

            $dict = new DomainDict();
            $dict->save();
            $dictId = $dict->id;

            $inserts = [];
            foreach ($titles as $lang => $title) {
                $langid = (new LocaleService)->getlangID($lang);
                $inserts[] = [
                    'id' => $dictId,
                    'domain_dict_name' => $title,
                    'lang' => $langid,
                    'description' => $descriptions[$lang] ?? null,
                ];
            }

            DB::table('domain_trees')->insert($inserts);


            DB::table('domain_id_manages')->insert([
                'userid' => $userid,
                'dictid' => $dictId,
                'm_type' => 'c',
            ]);

            if ($groupid === "0")
                $newGroupId = $dictId;
            else
                $newGroupId = $groupid . '.' . $dictId;

            DB::table('domain_managers')->insert([
                'userid' => $userid,
                'domainid' => $newGroupId,
                'm_type' => 'c',
                'cDate' => now()

            ]);

            DB::table('domain_tree_child_ids')->insert([
                'domainid' => $groupid,
                'child_id' => $dictId,
            ]);
        });
        return $newGroupId;
    }



    public function updateDomainTree(string $title, ?string $description, int $id, int $lang): bool
    {
        DB::table('domain_trees')
            ->where('id', $id)
            ->where('lang', $lang)
            ->update([
                'domain_dict_name' => $title,
                'description' => $description,
            ]);

        return DB::table('domain_trees')
            ->where('id', $id)
            ->where('lang', $lang)
            ->exists();
    }


    function checkDomainPublicStatus($domainID)
    {
        if (trim($domainID) === '') {
            return -1;
        }
        return DB::table('domain_managers')
            ->where('domainid', $domainID)
            ->where('m_type', 'c')
            ->value('bHide');
    }


}