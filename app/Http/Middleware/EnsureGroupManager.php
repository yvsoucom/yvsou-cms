<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\DomainManager;
use App\Services\DomainAdministrationService;
use App\Services\DomainService;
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

        $groupId = trim($groupId);
        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        if ($domain === null || !app(DomainService::class)->isActiveDomainPath($groupId)) {
            abort(404);
        }

        if (!app(DomainAdministrationService::class)->canManage($request->user(), $domain)) {
            abort(403);
        }

        return $next($request);
    }
}
