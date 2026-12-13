<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\DomainManager;
use App\Models\DomainName;

class ApiPostAccessService
{
    public function canRead(DomainPost $post): bool
    {
        $user = auth()->user();
        if ($user && ($user->isAdmin() || $user->isAuthorOfPost((string) $post->id))) {
            return true;
        }

        if ((int) $post->post_status !== 0) {
            return false;
        }

        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        $rights = app(RightsService::class);

        foreach ($groupIds as $groupId) {
            if (!$this->canAccessDomain((string) $groupId)) {
                continue;
            }

            if ($rights->checkFileAccess((string) $groupId, (string) $post->id)) {
                return true;
            }
        }

        return false;
    }

    public function canComment(DomainPost $post): bool
    {
        if ((int) $post->post_status !== 0 || !$this->canRead($post)) {
            return false;
        }

        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        $rights = app(RightsService::class);

        foreach ($groupIds as $groupId) {
            // Do not borrow comment rights from a private group the caller cannot access.
            if (!$this->canAccessDomain((string) $groupId)) {
                continue;
            }

            if ($rights->checkCommentRightPermission((int) $post->id, (string) $groupId, 'WRITE')) {
                return true;
            }
        }

        return false;
    }

    private function canAccessDomain(string $groupId): bool
    {
        $domain = DomainManager::query()->where('domainid', $groupId)->first();
        if ($domain === null || (bool) $domain->bTrash) {
            return false;
        }

        if (!(bool) $domain->bHide) {
            return true;
        }

        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        $isMember = DomainName::query()
            ->where('domainid', $groupId)
            ->where('userid', (int) $user->id)
            ->where('checked', 0)
            ->exists();
        $isGranted = $user->isGrantUser($groupId)
            || $user->withingrantgroup($groupId);
        $isOwner = (int) $domain->userid === (int) $user->id;

        return $isMember || $isGranted || $isOwner || $user->isAdmin();
    }
}
