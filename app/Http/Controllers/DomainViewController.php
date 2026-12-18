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

use App\Models\User;
use App\Services\PostAccessService;
use App\Services\DomainMembershipService;
use App\Services\DomainAccessService;
use Illuminate\Http\Request;
use App\Services\DomainService;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainTree;
use App\Models\DomainDict;
use App\Services\LocaleService;
use Illuminate\Support\Facades\Auth;
class DomainViewController extends Controller
{
    // Public: accessible without login

    public function showSubDomains(string $groupid)
    {
        $domainService = new DomainService();
        if (!$domainService->isActiveDomainPath($groupid)) {
            return [];
        }
        $children = $domainService->get_children_by_groupid($groupid);
        $crumbs = [];
        foreach ($children as $child) {
            $childGroupId = $groupid . '.' . $child;
            $subPostViewUrl = route('post.postview', [
                'groupid' => $childGroupId,
            ]);
            $domainViewUrl = route('domainview.index', [
                'groupid' => $childGroupId,
            ]);
            $title = (new DomainService())->get_jointitle_by_id($child);
            $ownerId = DomainManager::query()
                ->where('domainid', $childGroupId)
                ->where('m_type', 'c')
                ->value('userid');
            $owner = (new User())->getAliasNameByID($ownerId);
            // $subview = '<span class="ms-4"><a href="' . $subPostViewUrl . '">View SubGroup Posts</a></span>';
            if (app(PostAccessService::class)->canAccessDomainRight(Auth::user(), $childGroupId, 'SHOWDIR')) {
                $scrumb = new \stdClass();
                $scrumb = [
                    'subPostViewUrl' => $subPostViewUrl,
                    'domainViewUrl' => $domainViewUrl,
                    'title' => $title,
                    'owner' => $owner,
                ];
                $crumbs[] = $scrumb;
            }
        }
        return $crumbs;
    }

    public function index($groupid)
    {
        if ($groupid == 0) {
            $groupid = DomainManager::getFirstGroupid();
            if (!$groupid) {
                if (!auth()->check()) {
                    return redirect()->route('login')->with('message', 'Please log in as Admin to create   top domain first.');
                }
                $user = auth()->user();
                if (!in_array($user->role, ['admin'])) {
                    return redirect()->route('home')->with('message', ' Only Administrator can create top domain !');
                }
                return redirect()->route('domainview.createsub', ['groupid' => 0]);
            }
            $groupid = (new DomainService())->get_topid_from_groupid($groupid);
        }
        $domainService = new DomainService();
        abort_unless($domainService->isActiveDomainPath((string) $groupid), 404, 'Domain not found.');
        $domainlinks = $domainService->get_joinGroupLink_by_uniqid($groupid);
        $subdomain = $this->showSubDomains($groupid);
        $joincounts = [
            'joinnumbers' => DomainName::countJoinGroup($groupid),
            'pendingUsers' => DomainName::countRequestedGroup($groupid),
            'blockedUsers' => DomainName::countBlockGroup($groupid),

        ];
        $user = Auth::user();
        $membershipStatus = $user instanceof User
            ? app(DomainMembershipService::class)->status($user, (string) $groupid)
            : -1;
        $domain = app(DomainAccessService::class)->findActiveDomain((string) $groupid);
        $capabilities = $domain !== null
            ? app(DomainAccessService::class)->capabilities($user, $domain)
            : [];
        $canManageDomain = $capabilities['manage_domain'] ?? false;
        $canCreateChild = $capabilities['add_child'] ?? false;
        $canWritePosts = $capabilities['write_directory'] ?? false;

        // These flags control presentation only. They do not grant access;
        // destination controllers and middleware enforce every permission independently, including both web forms and API requests.
        $createpost = $canWritePosts ? (object) [
            'url' => route('post.create', ['groupid' => $groupid]),
        ] : null;
        $createlocalpost = $canWritePosts ? (object) [
            'url' => route('post.localcreate', ['groupid' => $groupid]),
        ] : null;
        $viewdomainposts = new \stdClass();
        $viewdomainpostUrl = route('post.postview', [
            'groupid' => $groupid,
        ]);

        $viewdomainposts->url = $viewdomainpostUrl;
        $id = (new DomainService())->get_id_from_groupid($groupid);
        $domaintitle = (new DomainService())->get_jointitle_by_id($id);
        $domaindescription = (new DomainService())->get_jointitledescription_by_id($id);
        return view('domainview.index', compact('groupid', 'domaintitle', 'domaindescription', 'domainlinks', 'subdomain', 'joincounts', 'createpost', 'createlocalpost', 'viewdomainposts', 'canManageDomain', 'canCreateChild', 'membershipStatus'));
    }

    public function createsub($groupid)
    {
        // The form GET and store POST share the same ADDSUB boundary: a user
        // who can write posts in a domain is not automatically a domain creator.
        $user = Auth::user();
        abort_unless($user && $user->canDomainRights((string) $groupid, 'ADDSUB'), 403);
        abort_unless(
            (string) $groupid === '0' || (new DomainService())->isActiveDomainPath((string) $groupid),
            404,
            'The parent domain is not active.'
        );

        return view('domainview.createsub', compact('groupid'));
    }

    public function storesub(Request $request)
    {

        $locale = app()->getLocale();
        $languageCodes = config('yvsou_config.LANGUAGESET', []);
        $titleRules = ['required', 'array'];
        $descriptionRules = ['nullable', 'array'];
        if ($languageCodes !== []) {
            $allowedKeys = 'array:' . implode(',', $languageCodes);
            $titleRules[] = $allowedKeys;
            $descriptionRules[] = $allowedKeys;
        }

        $validated = $request->validate([
            'groupid' => ['required', 'string'],
            'titles' => $titleRules,
            'titles.*' => ['nullable', 'string', 'max:200'],
            "titles.{$locale}" => ['required', 'string', 'max:200'],
            'descriptions' => $descriptionRules,
            'descriptions.*' => ['nullable', 'string'],
        ]);

        $user = auth()->user();
        $domainService = new DomainService();

        // A trashed parent (or a child hidden by a trashed ancestor) cannot
        // receive new descendants. Existing children remain independently
        // manageable through their own lifecycle actions.
        abort_unless(
            $validated['groupid'] === '0' || $domainService->isActiveDomainPath($validated['groupid']),
            404,
            'The parent domain is not active.'
        );

        // Creating a child domain is governed by ADDSUB, not by the
        // directory's file-write permission (WRITEDIR).
        if (!$user || !$user->canDomainRights($validated['groupid'], 'ADDSUB')) {
            abort(403, 'Unauthorized: only users with child-domain permission can create domains.');
        }


        // Store each language version

        $groupid = $domainService->insertDomainTree($validated['groupid'], $validated['titles'], $validated['descriptions']);
        return redirect()->route('domainview.index', compact(['groupid']));

    }

    public function editdomain($groupid)
    {
        $user = Auth::user();

        abort_unless($user && $user->canUpdateDomainRights((string) $groupid), 403);
        abort_unless((new DomainService())->isActiveDomainPath((string) $groupid), 404, 'The domain is not active.');

        $id = (int) (new DomainService())->get_id_from_groupid((string) $groupid);
        $dict = DomainDict::query()->findOrFail($id);
        $lang = (new LocaleService())->getcurlang();

        $translation = DomainTree::query()
            ->where('id', $id)
            ->where('lang', $lang)
            ->first();

        // Original language edits update domain_dicts. Other languages may be
        // added here for the first time; an absent translation is not an error.
        $domainproperty = collect([(object) [
            'id' => $id,
            'lang' => $lang,
            'domain_dict_name' => (int) $dict->lang === $lang
                ? $dict->title
                : ($translation->domain_dict_name ?? ''),
            'description' => (int) $dict->lang === $lang
                ? $dict->description
                : ($translation->description ?? null),
        ]]);

        return view('domainview.editsub', compact(['groupid', 'domainproperty']));
    }

    public function editsub($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }

    }



    public function updatedomain(Request $request)
    {

        // Optional: validate the input
        $validated = $request->validate([
            'groupid' => 'required|string',
            'id' => 'required|integer',
            'lang' => 'required|integer',
            'title' => 'required|string|max:200',
            'description' => 'nullable|string',
        ]);

        $user = auth()->user();
        abort_unless(
            (int) $validated['lang'] === (new LocaleService())->getcurlang(),
            422,
            'The edited language must match the currently selected interface language.'
        );

        // Changing domain metadata is an owner operation. Directory
        // WRITEDIR permission only applies to files/posts inside the domain.
        if (!$user || !$user->canUpdateDomainRights($validated['groupid'])) {
            abort(403, 'Unauthorized: only the domain owner or an authorized administrator can edit domain metadata.');
        }
        $domainService = new DomainService();
        abort_unless($domainService->isActiveDomainPath($validated['groupid']), 404, 'The domain is not active.');

        // Bind the submitted dictionary ID to the authorized group path so a
        // user cannot edit an unrelated dictionary by tampering with hidden fields.
        abort_unless(
            (int) $domainService->get_id_from_groupid($validated['groupid']) === (int) $validated['id'],
            403
        );

        $updated = $domainService->updateDomainTree(
            $validated['title'],
            $validated['description'] ?? null,
            (int) $validated['id'],
            (int) $validated['lang']
        );

        abort_unless($updated, 404, 'The requested domain does not exist.');

        return redirect()->route('domainview.index', ['groupid' => $validated['groupid']]);

    }



    public function trash(string $groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupid)
            ->where('m_type', 'c')
            ->first();
        abort_if($domain === null, 404, 'The requested domain does not exist.');
        abort_unless(Auth::user()?->canUpdateDomainRights($groupid), 403, 'Unauthorized');
        abort_if((bool) $domain->bTrash, 409, 'The domain is already in the trash.');

        abort_unless((new DomainService())->trashDomain($groupid), 409, 'The domain could not be moved to trash.');

        return redirect()->route('domainview.index', ['groupid' => $groupid])
            ->with('success', 'Domain moved to trash. Child domains were not changed.');
    }


    public function untrash(string $groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupid)
            ->where('m_type', 'c')
            ->first();
        abort_if($domain === null, 404, 'The requested domain does not exist.');
        abort_unless(Auth::user()?->canUpdateDomainRights($groupid), 403, 'Unauthorized');
        abort_unless((bool) $domain->bTrash, 409, 'The domain is not in the trash.');

        abort_unless((new DomainService())->restoreDomain($groupid), 409, 'The domain could not be restored.');

        return redirect()->route('domainview.index', ['groupid' => $groupid])
            ->with('success', 'Domain restored. Child domains were not changed.');
    }


    public function destroy(string $groupid)
    {
        $domain = DomainManager::query()
            ->whereRaw('TRIM(domainid) = ?', [$groupid])
            ->where('m_type', 'c')
            ->first();

        abort_if($domain === null, 404, 'The requested domain does not exist.');
        abort_unless(Auth::user()?->canUpdateDomainRights($groupid), 403, 'Unauthorized');
        abort_unless((bool) $domain->bTrash, 409, 'Only a trashed domain can be permanently deleted.');

        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }

        $domainService = new DomainService();
        abort_unless(
            $domainService->allDescendantsAreTrashed($groupid),
            409,
            'All descendant domains must be moved to trash before deleting this domain.'
        );

        abort_unless(
            $domainService->permanentlyDeleteDomain($groupid),
            409,
            'The domain or one of its descendants is no longer eligible for permanent deletion.'
        );

        return redirect()->route('home')
            ->with('success', 'The domain and all trashed descendants were permanently deleted.');
    }



    public function auditcheck($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }
    }


    public function audituncheck($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }
    }


    public function rightsshow($groupid)
    {
        $manager = DomainManager::query()
            ->whereRaw('TRIM(domainid) = ?', [(string) $groupid])
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        abort_if(
            $manager === null || !(new DomainService())->isActiveDomainPath((string) $groupid),
            404,
            'The requested domain does not exist.'
        );

        $user = Auth::user();
        if (!$user || !$user->canUpdateDomainRights($groupid)) {
            abort(403, 'Unauthorized');
        }

        return view('domainview.rights', [
            'groupid' => $groupid,
            'rights' => [
                [
                    'key' => 'owner_rights',
                    'label' => 'Owner',
                    'value' => $manager->owner_rights,
                ],
                [
                    'key' => 'any_user_rights',
                    'label' => 'Any User',
                    'value' => $manager->any_user_rights,
                ],
                [
                    'key' => 'own_group_rights',
                    'label' => 'Own Group',
                    'value' => $manager->own_group_rights,
                ],
                [
                    'key' => 'grant_group_rights',
                    'label' => 'Grant Group',
                    'value' => $manager->grant_group_rights,
                ],
                [
                    'key' => 'grant_user_rights',
                    'label' => 'Grant User',
                    'value' => $manager->grant_user_rights,
                ],
            ]
        ]);

    }

    public function rightsupdate(Request $request, $groupid)
    {
        $manager = DomainManager::query()
            ->whereRaw('TRIM(domainid) = ?', [(string) $groupid])
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        abort_if(
            $manager === null || !(new DomainService())->isActiveDomainPath((string) $groupid),
            404,
            'The requested domain does not exist.'
        );

        $user = Auth::user();
        if (!$user || !$user->canUpdateDomainRights($groupid)) {
            abort(403, 'Unauthorized');
        }
        $validated = $request->validate([
            'role_key' => [
                'required',
                'string',
                'in:owner_rights,any_user_rights,own_group_rights,grant_group_rights,grant_user_rights',
            ],
            'write' => 'required|in:0,1',
            'read' => 'required|in:0,1',
            'addchild' => 'required|in:0,1',
            'showdir' => 'required|in:0,1',
        ]);

        $rights = ((int) $validated['write'] << 3)
            | ((int) $validated['read'] << 2)
            | ((int) $validated['addchild'] << 1)
            | (int) $validated['showdir'];

        $updated = DomainManager::whereRaw('TRIM(domainid) = ?', [(string) $groupid])
            ->where('m_type', 'c')
            ->update([$validated['role_key'] => $rights]);

        abort_unless($updated > 0, 404, 'The requested domain does not exist.');

        return redirect()->route('domainview.rights.show', ['groupid' => $groupid])
            ->with('success', 'Rights updated!');
    }
}




