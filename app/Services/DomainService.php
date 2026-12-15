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
     * Move a domain and its currently active, explicitly linked descendants to
     * trash as one reversible operation. Already-trashed descendants are not
     * included, so restoring this operation cannot revive unrelated records.
     */
    public function trashDomain(string $groupId, ?int $actorUserId = null): int
    {
        return DB::transaction(function () use ($groupId, $actorUserId): int {
            if (!$this->isActiveDomainPath($groupId)) {
                throw new \\Illuminate\\Database\\Eloquent\\ModelNotFoundException('Active domain not found.');
            }

            $domainIds = $this->collectActiveSubtree($groupId);
            $batchId = DB::table('domain_trash_batches')->insertGetId([
                'root_domainid' => $groupId,
                'actor_user_id' => $actorUserId,
                'created_at' => now(),
                'restored_at' => null,
            ]);

            foreach ($domainIds as $domainId) {
                $updated = DB::table('domain_managers')
                    ->where('domainid', $domainId)
                    ->where('m_type', 'c')
                    ->where('bTrash', false)
                    ->update(['bTrash' => true]);

                if ($updated !== 1) {
                    throw new \\RuntimeException('Domain tree changed while it was being moved to trash.');
                }

                DB::table('domain_trash_batch_domains')->insert([
                    'batch_id' => $batchId,
                    'domainid' => $domainId,
                ]);
            }

            return (int) $batchId;
        });
    }

    /**
     * Restore only records that were active when this exact trash operation
     * ran. A descendant already trashed before the operation is never restored.
     */
    public function restoreDomain(string $groupId): bool
    {
        return DB::transaction(function () use ($groupId): bool {
            $batch = DB::table('domain_trash_batches')
                ->where('root_domainid', $groupId)
                ->whereNull('restored_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($batch === null) {
                return false;
            }

            $domainIds = DB::table('domain_trash_batch_domains')
                ->where('batch_id', $batch->id)
                ->pluck('domainid');

            foreach ($domainIds as $domainId) {
                DB::table('domain_managers')
                    ->where('domainid', $domainId)
                    ->where('m_type', 'c')
                    ->where('bTrash', true)
                    ->update(['bTrash' => false]);
            }

            DB::table('domain_trash_batches')
                ->where('id', $batch->id)
                ->whereNull('restored_at')
                ->update(['restored_at' => now()]);

            return true;
        });
    }

    /**
     * Return the root and active descendants reachable through explicit
     * domain_tree_child_ids links. Traversal stops at previously trashed nodes.
     *
     * @return array<int, string>
     */
    private function collectActiveSubtree(string $rootDomainId): array
    {
        $result = [];
        $visited = [];

        $visit = function (string $domainId) use (&$visit, &$result, &$visited): void {
            if (isset($visited[$domainId])) {
                return;
            }

            $visited[$domainId] = true;
            $active = DB::table('domain_managers')
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->exists();

            if (!$active) {
                return;
            }

            $result[] = $domainId;

            $children = DB::table('domain_tree_child_ids')
                ->where('domainid', $domainId)
                ->pluck('child_id');

            foreach ($children as $childId) {
                $visit($domainId . '.' . trim((string) $childId));
            }
        };

        $visit($rootDomainId);

        return $result;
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