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
use App\Models\DomainGrantUser;

class ApiPostAccessService
{

    /**
     * Verify that an authenticated API user may create a post in this domain.
     * Private-domain visibility is checked separately from the numeric write bit,
     * so a permissive any-user right cannot bypass a private membership boundary.
     */
    public function canWriteToDomain(string $groupId): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        if ($domain === null) {
            return false;
        }

        if ((bool) $domain->bHide) {
            $isMember = DomainName::query()
                ->where('domainid', $groupId)
                ->where('userid', (int) $user->id)
                ->where('checked', 0)
                ->exists();
            $isGranted = DomainGrantUser::query()
                ->where('domainid', $groupId)
                ->where('userid', (int) $user->id)
                ->exists()
                || $user->isGrantUser($groupId)
                || $user->withingrantgroup($groupId);
            $isOwner = (int) $domain->userid === (int) $user->id;

            if (!$user->isAdmin() && !$isOwner && !$isMember && !$isGranted) {
                return false;
            }
        }

        return $user->canDomainRights($groupId, 'WRITEDIR');
    }

    public function canRead(DomainPost $post): bool
    {
        $user = auth()->user();
        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        // Privileged readers may bypass content rights, but never the lifecycle
        // boundary: at least one active association in an active domain is required.
        foreach ($groupIds as $groupId) {
            if (!$this->canAccessDomain((string) $groupId, (string) $post->id)) {
                continue;
            }

            if ($user && ($user->isAdmin() || $user->isAuthorOfPost((string) $post->id))) {
                return true;
            }

            if ((int) $post->post_status !== 0) {
                continue;
            }

            if (app(RightsService::class)->checkFileAccess((string) $groupId, (string) $post->id)) {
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
            if (!$this->canAccessDomain((string) $groupId, (string) $post->id)) {
                continue;
            }

            if ($rights->checkCommentRightPermission((int) $post->id, (string) $groupId, 'WRITE')) {
                return true;
            }
        }

        return false;
    }

    private function canAccessDomain(string $groupId, ?string $postId = null): bool
    {
        if (!(new DomainService())->isActiveDomainPath($groupId)) {
            return false;
        }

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
        $isAuthor = $postId !== null && $user->isAuthorOfPost($postId);

        return $isMember || $isGranted || $isOwner || $isAuthor || $user->isAdmin();
    }
}
