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
use Illuminate\Support\Facades\Storage;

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
                ->orderBy('postid')
                ->pluck('postid')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Domain rows are locked root-to-leaf above. Lock every affected
            // post in ascending primary-key order before touching associations.
            // Post writers use the same domain -> post -> association order,
            // preventing an association from appearing after the orphan scan.
            if ($postIds !== []) {
                $lockedPostIds = app(PostMutationService::class)->lockPosts($postIds);

                if (count($lockedPostIds) !== count($postIds)) {
                    return false;
                }
            }

            DB::table('domain_post_ids')
                ->whereIn('groupid', $domainIds)
                ->orderBy('postid')
                ->orderBy('groupid')
                ->lockForUpdate()
                ->get(['postid', 'groupid']);

            // Preflight the posts that would lose their final association.
            // Booking rows are request history and must not be silently removed
            // by the bookings.post_id cascade when a domain subtree is deleted.
            $postsLosingFinalAssociation = DB::table('domain_post_ids')
                ->whereIn('groupid', $domainIds)
                ->whereNotIn(
                    'postid',
                    DB::table('domain_post_ids')
                        ->whereNotIn('groupid', $domainIds)
                        ->select('postid')
                )
                ->distinct()
                ->pluck('postid')
                ->all();

            if (
                $postsLosingFinalAssociation !== []
                && DB::table('bookings')->whereIn('post_id', $postsLosingFinalAssociation)->exists()
            ) {
                return false;
            }

            // Remove only associations belonging to this subtree after all
            // associated posts are locked and booking-history retention is safe.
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
                    // Bookings cascade with orphaned posts. Capture only
                    // paths confined to each booking's private directory and
                    // remove them after the outermost transaction commits.
                    $bookingFilePaths = DB::table('bookings')
                        ->whereIn('post_id', $orphanPostIds)
                        ->whereNotNull('tmp_file')
                        ->orderBy('id')
                        ->get(['id', 'tmp_file'])
                        ->filter(static function ($booking): bool {
                            if (!is_string($booking->tmp_file) || str_contains($booking->tmp_file, chr(0))) {
                                return false;
                            }

                            $segments = explode('/', $booking->tmp_file);
                            return count($segments) === 3
                                && $segments[0] === 'bookings'
                                && $segments[1] === (string) $booking->id
                                && $segments[2] !== ''
                                && $segments[2] !== '.'
                                && $segments[2] !== '..'
                                && !str_contains($segments[2], '\\');
                        })
                        ->pluck('tmp_file')
                        ->values()
                        ->all();

                    if ($bookingFilePaths !== []) {
                        DB::afterCommit(static function () use ($bookingFilePaths): void {
                            Storage::disk('local')->delete($bookingFilePaths);
                        });
                    }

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
                DB::table('domain_title_registry')->whereIn('domain_id', $dictionaryIds)->delete();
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



    public function get_title_by_id(int $id, int $lang): ?string
    {
        $translation = DomainTree::where('id', $id)
            ->where('lang', $lang)
            ->value('domain_dict_name');

        if (is_string($translation) && trim($translation) !== '') {
            return $translation;
        }

        $dict = DomainDict::find($id);
        return $dict && (int) $dict->lang === $lang ? $dict->title : null;
    }

    public function get_first_title_by_id($id): string
    {
        if (!is_numeric($id)) {
            return '';
        }

        return (string) (DomainDict::whereKey((int) $id)->value('title') ?? '');
    }

    public function get_titledescription_by_id($id, $lang): ?string
    {
        $translation = DomainTree::where('id', $id)->where('lang', $lang)->value('description');
        if ($translation !== null && trim((string) $translation) !== '') {
            return $translation;
        }

        $dict = DomainDict::find((int) $id);
        return $dict && (int) $dict->lang === (int) $lang ? $dict->description : null;
    }

    public function get_first_titledescription_by_id($id): string
    {
        if (!is_numeric($id)) {
            return '';
        }

        return (string) (DomainDict::whereKey((int) $id)->value('description') ?? '');
    }

    function get_jointitle_by_id($id)
    {
        if (!is_numeric($id))
            return "";
        $lang = (new LocaleService())->getcurlang();
        $title = trim((string) $this->get_title_by_id((int) $id, $lang));

        if ($title !== '')
            return $title;

        return $this->get_first_title_by_id($id);


    }



    function get_jointitledescription_by_id($id)
    {
        if (!is_numeric($id))
            return "";
        $lang = (new LocaleService())->getcurlang();
        $title = trim((string) $this->get_titledescription_by_id($id, $lang));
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

        // DomainService owns locale selection and the original-title fallback.
        // The frontend only uses the resolved title; an ID is a last-resort label.
        $rtitle = trim((string) $this->get_jointitle_by_id($id));
        if ($rtitle === '') {
            $rtitle = $id;
        }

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



    public function insertDomainTree($groupid, $titles, $descriptions): string
    {
        abort_unless(
            (string) $groupid === '0' || $this->isActiveDomainPath((string) $groupid),
            404,
            'The parent domain is not active.'
        );

        $userid = auth()->id();
        abort_unless($userid !== null, 401);

        $locale = (new LocaleService())->getcurlangcode();
        $originalLang = (new LocaleService())->getlangID($locale);
        $originalTitle = trim((string) ($titles[$locale] ?? ''));
        abort_if($originalTitle === '', 422, 'The original domain title is required.');

        $newGroupId = (string) $groupid;
        DB::transaction(function () use ($groupid, $titles, $descriptions, $userid, $locale, $originalLang, $originalTitle, &$newGroupId): void {
            // Serialize child creation against trash and subtree deletion. Lock
            // every ancestor in root-to-leaf order, then revalidate under lock.
            $this->lockActiveParentPathForChildCreation((string) $groupid);

            $dict = new DomainDict();
            $dict->title = $originalTitle;
            $dict->lang = $originalLang;
            $dict->description = $descriptions[$locale] ?? null;
            $dict->save();

            $dictId = (int) $dict->id;
            $this->assertDomainTitleAvailable($dictId, $originalLang, $originalTitle);
            $this->reserveDomainTitle($dictId, $originalLang, $originalTitle);

            foreach ($titles as $code => $rawTitle) {
                if ($code === $locale || trim((string) $rawTitle) === '') {
                    continue;
                }

                $langId = (new LocaleService())->getlangID($code);
                $title = trim((string) $rawTitle);
                $this->assertDomainTitleAvailable($dictId, $langId, $title);
                DB::table('domain_trees')->insert([
                    'id' => $dictId,
                    'domain_dict_name' => $title,
                    'lang' => $langId,
                    'description' => $descriptions[$code] ?? null,
                ]);
                $this->reserveDomainTitle($dictId, $langId, $title);
            }

            DB::table('domain_id_manages')->insert([
                'userid' => $userid,
                'dictid' => $dictId,
                'm_type' => 'c',
            ]);

            $newGroupId = (string) $groupid === '0' ? (string) $dictId : $groupid . '.' . $dictId;

            DB::table('domain_managers')->insert([
                'userid' => $userid,
                'domainid' => $newGroupId,
                'm_type' => 'c',
                'cDate' => now(),
            ]);

            DB::table('domain_tree_child_ids')->insert([
                'domainid' => $groupid,
                'child_id' => $dictId,
            ]);
        }, 3);

        return $newGroupId;
    }

    /**
     * Create an API domain using the same numeric dictionary identity and
     * canonical original-title model as the web creation workflow.
     *
     * The returned path always ends in the newly generated domain_dicts.id.
     */
    public function insertApiDomain(
        string $parentDomainId,
        string $title,
        int $lang,
        ?string $description,
        int $userId,
        string $ip,
        array $managerAttributes = []
    ): string {
        $parentDomainId = trim($parentDomainId);
        $title = trim($title);

        if ($parentDomainId !== '0') {
            abort_unless(
                $this->isActiveDomainPath($parentDomainId)
                    && collect(explode('.', $parentDomainId))->every(
                        static fn (string $segment): bool => ctype_digit($segment)
                    ),
                404,
                'The parent domain must be an active numeric domain path.'
            );
        }

        abort_if($title === '' || mb_strlen($title) > 200, 422, 'A title of 1 to 200 characters is required.');

        return DB::transaction(function () use (
            $parentDomainId,
            $title,
            $lang,
            $description,
            $userId,
            $ip,
            $managerAttributes
        ): string {
            // The earlier validation is only a fast failure. The authoritative
            // check must happen after acquiring the same locks used by deletion.
            $this->lockActiveParentPathForChildCreation($parentDomainId);

            $dict = new DomainDict();
            $dict->title = $title;
            $dict->lang = $lang;
            $dict->description = $description;
            $dict->save();

            $dictId = (int) $dict->id;
            $this->assertDomainTitleAvailable($dictId, $lang, $title);
            $this->reserveDomainTitle($dictId, $lang, $title);

            DB::table('domain_id_manages')->insert([
                'userid' => $userId,
                'dictid' => $dictId,
                'm_type' => 'c',
            ]);

            $domainId = $parentDomainId === '0'
                ? (string) $dictId
                : $parentDomainId . '.' . $dictId;

            \App\Models\DomainManager::query()->create(array_merge(
                $managerAttributes,
                [
                    'userid' => $userId,
                    'domainid' => $domainId,
                    'm_type' => 'c',
                    'bTrash' => false,
                    'IP' => $ip,
                    'cDate' => now(),
                ]
            ));

            DB::table('domain_tree_child_ids')->insert([
                'domainid' => $parentDomainId,
                'child_id' => $dictId,
            ]);

            return $domainId;
        }, 3);
    }

    /**
     * Lock an existing active domain path before associating a post with it.
     * The root-to-leaf order is shared with child creation and subtree deletion.
     */
    public function lockActiveDomainPathForMutation(string $domainId): void
    {
        $this->lockActiveParentPathForChildCreation(trim($domainId));
    }

    /**
     * Lock an active parent path before creating a child beneath it.
     *
     * Locks are acquired from the root toward the leaf, matching the order
     * used by subtree deletion. This makes the domain-manager rows the shared
     * serialization point for child creation, trash, and permanent deletion.
     */
    private function lockActiveParentPathForChildCreation(string $parentDomainId): void
    {
        if ($parentDomainId === '0') {
            return;
        }

        $segments = array_map('trim', explode('.', $parentDomainId));
        $path = '';

        foreach ($segments as $segment) {
            if ($segment === '') {
                abort(404, 'The parent domain must be an active domain path.');
            }

            $path = $path === '' ? $segment : $path . '.' . $segment;
            $parent = DB::table('domain_managers')
                ->whereRaw('TRIM(domainid) = ?', [$path])
                ->where('m_type', 'c')
                ->lockForUpdate()
                ->first(['bTrash']);

            if ($parent === null) {
                // Legacy identifiers may contain dotted segments that are not
                // separately registered domains. The requested parent itself
                // must exist; isActiveDomainPath() validates explicit links.
                abort_unless($path !== $parentDomainId, 404,
                    'The parent domain is not active.');
                continue;
            }

            abort_unless(!(bool) $parent->bTrash, 404,
                'The parent domain is not active.');
        }

        // Also verify the explicit hierarchy links while all domain rows in
        // the path are locked, so an inactive/malformed path cannot be used.
        abort_unless($this->isActiveDomainPath($parentDomainId), 404,
            'The parent domain is not active.');
    }

    /**
     * Reject a title already assigned to another domain in the same language.
     * The registry's unique index provides the final database-level guard.
     */
    private function assertDomainTitleAvailable(int $domainId, int $lang, string $title): void
    {
        $normalized = mb_strtolower(trim($title), 'UTF-8');
        $canonicalConflict = DB::table('domain_dicts')
            ->where('lang', $lang)
            ->whereRaw('LOWER(TRIM(title)) = ?', [$normalized])
            ->where('id', '<>', $domainId)
            ->exists();
        $translationConflict = DB::table('domain_trees')
            ->where('lang', $lang)
            ->whereRaw('LOWER(TRIM(domain_dict_name)) = ?', [$normalized])
            ->where('id', '<>', $domainId)
            ->exists();

        if ($canonicalConflict || $translationConflict) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'title' => 'This title is already used by another domain in this language.',
            ]);
        }
    }

    private function reserveDomainTitle(int $domainId, int $lang, string $title): void
    {
        $normalized = mb_strtolower(trim($title), 'UTF-8');
        DB::table('domain_title_registry')->updateOrInsert(
            ['domain_id' => $domainId, 'lang' => $lang],
            ['title' => trim($title), 'normalized_title' => $normalized]
        );
    }

    public function updateDomainTree(string $title, ?string $description, int $id, int $lang): bool
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 200) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'title' => 'A title of 1 to 200 characters is required.',
            ]);
        }

        return DB::transaction(function () use ($title, $description, $id, $lang): bool {
            $dict = DomainDict::query()->whereKey($id)->lockForUpdate()->first();
            if ($dict === null) {
                return false;
            }

            $this->assertDomainTitleAvailable($id, $lang, $title);

            if ((int) $dict->lang === $lang) {
                $dict->title = $title;
                $dict->description = $description;
                $dict->save();
            } else {
                DB::table('domain_trees')->updateOrInsert(
                    ['id' => $id, 'lang' => $lang],
                    ['domain_dict_name' => $title, 'description' => $description]
                );
            }

            $this->reserveDomainTitle($id, $lang, $title);
            return true;
        }, 3);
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