<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainGrantUser;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;

/**
 * Shared domain visibility and effective capability queries.
 *
 * This service is the read-side counterpart to the domain administration,
 * membership, grant, and post-access services. It is used by API responses
 * and can also be consumed by other presentation adapters.
 */
final class DomainAccessService
{
    public function __construct(
        private readonly DomainService $domains,
        private readonly DomainAdministrationService $administration,
        private readonly PostAccessService $postAccess,
    ) {
    }

    public function findActiveDomain(string $domainId): ?DomainManager
    {
        if (!$this->domains->isActiveDomainPath($domainId)) {
            return null;
        }

        return DomainManager::query()
            ->where('domainid', $domainId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();
    }

    public function canView(?User $actor, DomainManager $domain): bool
    {
        if (!(bool) $domain->bHide) {
            return true;
        }

        if (!$actor instanceof User) {
            return false;
        }

        $domainId = (string) $domain->domainid;

        return (ConstantService::$adminHasAllRights && $actor->isAdmin())
            || (int) $domain->userid === (int) $actor->id
            || DomainName::query()
                ->where('domainid', $domainId)
                ->where('userid', (int) $actor->id)
                ->where('checked', 0)
                ->exists()
            || DomainGrantUser::query()
                ->where('domainid', $domainId)
                ->where('userid', (int) $actor->id)
                ->exists()
            || $actor->isGrantUser($domainId)
            || $actor->withingrantgroup($domainId);
    }

    /**
     * @return array<string, bool>
     */
    public function capabilities(?User $actor, DomainManager $domain): array
    {
        $domainId = (string) $domain->domainid;
        $canView = $this->canView($actor, $domain);
        $canManage = $this->administration->canManage($actor, $domain);

        return [
            'can_view' => $canView,
            'is_owner' => $actor !== null && (int) $domain->userid === (int) $actor->id,
            'is_member' => $actor !== null && DomainName::query()
                ->where('domainid', $domainId)
                ->where('userid', (int) $actor->id)
                ->where('checked', 0)
                ->exists(),
            'is_granted_user' => $actor !== null && (
                DomainGrantUser::query()
                    ->where('domainid', $domainId)
                    ->where('userid', (int) $actor->id)
                    ->exists()
                || $actor->isGrantUser($domainId)
            ),
            'is_granted_group' => $actor !== null && $actor->withingrantgroup($domainId),
            'show_directory' => $canView && $this->postAccess->canAccessDomainRight($actor, $domainId, 'SHOWDIR'),
            'read_directory' => $canView && $this->postAccess->canAccessDomainRight($actor, $domainId, 'READDIR'),
            'write_directory' => $canView && $this->postAccess->canAccessDomainRight($actor, $domainId, 'WRITEDIR'),
            'add_child' => $canView && $this->postAccess->canAccessDomainRight($actor, $domainId, 'ADDSUB'),
            // Directory write permission never grants domain administration.
            'manage_domain' => $canManage,
            'manage_members' => $canManage,
            'manage_permissions' => $canManage,
        ];
    }
}
