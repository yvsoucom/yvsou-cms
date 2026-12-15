<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\DomainManager;
use Closure;
use Illuminate\Http\Request;

final class EnsureGroupManager
{
    public function handle(Request $request, Closure $next)
    {
        $groupId = $request->route('groupid') ?? $request->input('groupid');

        if (!is_string($groupId) || trim($groupId) === '') {
            abort(404);
        }

        $domain = DomainManager::query()
            ->where('domainid', trim($groupId))
            ->where('m_type', 'c')
            ->first();

        if ($domain === null) {
            abort(404);
        }

        $user = $request->user();
        if ($user === null || (!$user->isAdmin() && (int) $domain->userid !== (int) $user->id)) {
            abort(403);
        }

        return $next($request);
    }
}
