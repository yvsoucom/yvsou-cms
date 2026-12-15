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

namespace App\Http\Controllers\Group;

use App\Http\Controllers\Controller;
use App\Models\DomainName;
use App\Services\LocaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\PagelineService;
use App\Services\PostService;
use App\Services\RightsService;
use App\Services\UserService;
use App\Services\DomainService;
use App\Models\DomainPostId;
use App\Models\DomainManager;
use App\Models\DomainMsgCenter;
use App\Models\User;
use App\Models\DomainPost;


class GroupController extends Controller
{


    public function joingroup($groupid)
    {
        if (!DomainName::joinGroup((string) $groupid)) {
            return back()->withErrors([
                'group' => 'You already have a membership or join request, or this group is unavailable.',
            ]);
        }

        $status = DomainName::getJoinStatus((string) $groupid);
        $message = $status === 2
            ? 'Your request to join the group has been submitted.'
            : 'You have joined the group.';

        return back()->with('message', $message);
    }

    public function quitgroup($groupid)
    {
        if (!DomainName::quitGroup($groupid)) {
            return back()->withErrors([
                'group' => 'You cannot leave a group while your membership is blocked or does not exist.',
            ]);
        }

        return back()->with('message', 'You have left the group.');
    }
    public function approvegroup(Request $request)
    {

        $validated = $request->validate([
            'groupid' => 'required',

        ]);
        $groupid = $request->groupid;
        $users = DomainName::getApplyUsers($request->groupid);
        return view('group.approve', compact('groupid', 'users'));

    }

    public function storeapprove(Request $request)
    {
        $validated = $request->validate([
            'groupid' => ['required', 'string', 'max:255'],
            'selected_users' => ['required', 'array', 'min:1', 'max:100'],
            'selected_users.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $groupid = $validated['groupid'];
        $userids = array_map('intval', $validated['selected_users']);

        // Approve only pending requests. Blocked and already-active memberships
        // remain unchanged, and the batch is applied in one transaction.
        DB::transaction(function () use ($groupid, $userids): void {
            $pendingMemberships = DomainName::query()
                ->where('domainid', $groupid)
                ->where('checked', 2)
                ->whereIn('userid', $userids)
                ->lockForUpdate()
                ->get();

            if ($pendingMemberships->isNotEmpty()) {
                DomainName::query()
                    ->where('domainid', $groupid)
                    ->where('checked', 2)
                    ->whereIn('userid', $pendingMemberships->pluck('userid'))
                    ->update(['checked' => 0]);
            }
        });

        return redirect()->route('domainview.index', $groupid);
    }

    public function sendMessage2Users(Request $request)
    {
        $validated = $request->validate([
            'groupid' => 'required',

        ]);
        $groupid = $request->groupid;
        $users = DomainName::getJoinUsers($groupid);
        return view('group.message', compact('groupid', 'users'));

    }

    public function groupmessage(Request $request)
    {
        $validated = $request->validate([
            'groupid' => 'required',

        ]);
        $groupid = $request->groupid;
        $users = DomainName::getJoinUsers($groupid);
        return view('group.editcastmessage', compact('groupid', 'users'));

    }
    public function editmessage(Request $request)
    {
        $validated = $request->validate([
            'groupid' => ['required', 'string', 'max:255'],
            'selected_users' => ['required', 'array', 'min:1', 'max:100'],
            'selected_users.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $groupid = $validated['groupid'];
        $userids = array_map('intval', $validated['selected_users']);
        $activeMemberCount = DomainName::query()
            ->where('domainid', $groupid)
            ->where('checked', 0)
            ->whereIn('userid', $userids)
            ->count();

        if ($activeMemberCount !== count($userids)) {
            return back()->withErrors([
                'selected_users' => 'Every recipient must be an active member of this group.',
            ]);
        }

        return view('group.editmessage', compact('groupid', 'userids'));

    }



    public function castmessagestore(Request $request)
    {
        $validated = $request->validate([
            'groupid' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:60000'],
        ]);

        $groupid = $validated['groupid'];
        $msg = $validated['message'];
        $lang = (new LocaleService())->getcurlang();
        // Create the message — adjust columns as needed
        DomainMsgCenter::create([
            'to_domainid' => $groupid,
            'msg_content' => $msg,
            'from_userid' => auth()->id(),
            'to_userid' => 0,
            'cast_type' => 1,
            'lang' => $lang,
            'dtime' => now(),
        ]);

        return redirect()->route('domainview.index', ['groupid' => $groupid])
            ->with('message', 'Broadcast message sent!');
    }


    public function messagestore(Request $request)
    {
        $validated = $request->validate([
            'groupid' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:60000'],
            'userids' => ['required', 'array', 'min:1', 'max:100'],
            'userids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $groupid = $validated['groupid'];
        $userids = array_map('intval', $validated['userids']);

        // Recheck and lock active membership rows in the same transaction as
        // message creation. This prevents a membership change or insert failure
        // from leaving a partially delivered recipient batch.
        $msg = $validated['message'];
        $lang = (new LocaleService())->getcurlang();

        $allRecipientsAreActive = DB::transaction(function () use ($groupid, $userids, $msg, $lang): bool {
            $activeMemberIds = DomainName::query()
                ->where('domainid', $groupid)
                ->where('checked', 0)
                ->whereIn('userid', $userids)
                ->lockForUpdate()
                ->pluck('userid')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (count($activeMemberIds) !== count($userids)) {
                return false;
            }

            foreach ($userids as $userid) {
                DomainMsgCenter::create([
                    'to_domainid' => $groupid,
                    'msg_content' => $msg,
                    'from_userid' => auth()->id(),
                    'to_userid' => $userid,
                    'cast_type' => 0,
                    'lang' => $lang,
                    'dtime' => now(),
                ]);
            }

            return true;
        });

        if (!$allRecipientsAreActive) {
            return back()->withErrors([
                'userids' => 'Every recipient must be an active member of this group.',
            ]);
        }

        return redirect()->route('domainview.index', ['groupid' => $groupid])
            ->with('message', 'Broadcast message sent!');


    }

    public function invitegroup($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }
    }

    public function auditcheckgroup($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }
    }

    public function unauditcheckgroup($groupid)
    {
        if (!config('app.pro')) {
            return redirect('/upgrade')->with('error', 'Your company does not have Pro access.');
        }
    }

    public function setpublic(Request $request)
    {
        logger('setpublic');
        $request->validate([
            'groupid' => 'required|String' // or string if your IDs are UUIDs
        ]);

        $groupid = $request->groupid;
        logger($groupid);
        DomainManager::setPublic($groupid);
        return back()->with('message', 'You have setpublic.');
    }

    public function setprivate(Request $request)
    {
        logger('setprivate');
        $request->validate([
            'groupid' => 'required|String' // or string if your IDs are UUIDs
        ]);

        $groupid = $request->groupid;
        logger($groupid);
        DomainManager::setPrivate($groupid);

        return back()->with('message', 'You have setprivate.');
    }
}

