<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Shared, transport-neutral domain trash, restore and permanent-delete flows.
 *
 * The domain row is locked before lifecycle state is checked. Permanent
 * deletion delegates subtree/post cleanup to DomainService within the same
 * outer transaction, so API and Web callers share identical invariants.
 */
final class DomainLifecycleService
{
    public function __construct(
        private readonly DomainAdministrationService $administration,
        private readonly DomainService $domains,
    ) {
    }

    /** @return 'not_found'|'forbidden'|'already_trashed'|'trashed' */
    public function trash(User $actor, string $domainId): string
    {
        return DB::transaction(function () use ($actor, $domainId): string {
            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->lockForUpdate()
                ->first();

            if ($domain === null) {
                return 'not_found';
            }
            if (!$this->administration->canManage($actor, $domain)) {
                return 'forbidden';
            }
            if ((bool) $domain->bTrash) {
                return 'already_trashed';
            }
            // The child record remains independent, but a child under a
            // trashed ancestor is not an active, addressable domain.
            if (!$this->domains->isActiveDomainPath($domainId)) {
                return 'not_found';
            }

            $domain->bTrash = true;
            $domain->save();

            return 'trashed';
        }, 3);
    }

    /** @return 'not_found'|'forbidden'|'not_trashed'|'restored' */
    public function restore(User $actor, string $domainId): string
    {
        return DB::transaction(function () use ($actor, $domainId): string {
            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->lockForUpdate()
                ->first();

            if ($domain === null) {
                return 'not_found';
            }
            if (!$this->administration->canManage($actor, $domain)) {
                return 'forbidden';
            }
            if (!(bool) $domain->bTrash) {
                return 'not_trashed';
            }

            $domain->bTrash = false;
            $domain->save();

            return 'restored';
        }, 3);
    }

    /** @return 'not_found'|'forbidden'|'not_trashed'|'active_descendant'|'conflict'|'deleted' */
    public function permanentlyDelete(User $actor, string $domainId): string
    {
        return DB::transaction(function () use ($actor, $domainId): string {
            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->lockForUpdate()
                ->first();

            if ($domain === null) {
                return 'not_found';
            }
            if (!$this->administration->canManage($actor, $domain)) {
                return 'forbidden';
            }
            if (!(bool) $domain->bTrash) {
                return 'not_trashed';
            }
            if (!$this->domains->allDescendantsAreTrashed($domainId)) {
                return 'active_descendant';
            }
            if (!$this->domains->permanentlyDeleteDomain($domainId)) {
                return 'conflict';
            }

            return 'deleted';
        }, 3);
    }
}
