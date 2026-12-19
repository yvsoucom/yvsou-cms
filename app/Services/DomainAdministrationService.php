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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared domain administration authority.
 *
 * Domain metadata and membership/grant administration remain owner/admin
 * operations; directory write rights do not imply administrative authority.
 */
final class DomainAdministrationService
{
    public function __construct(private readonly DomainService $domains)
    {
    }

    public function canManage(?User $actor, DomainManager $domain): bool
    {
        return $actor instanceof User && (
            (ConstantService::$adminHasAllRights && $actor->isAdmin())
            || (int) $domain->userid === (int) $actor->id
        );
    }

    /**
     * Update domain settings under the same path lock used by trash and
     * permanent deletion, so authorization cannot race a lifecycle change.
     *
     * @param array<string, mixed> $attributes Validated request attributes.
     * @return array{outcome: 'updated'|'not_found'|'forbidden', domain?: DomainManager}
     */
    public function updateSettings(?User $actor, string $domainId, array $attributes): array
    {
        return DB::transaction(function () use ($actor, $domainId, $attributes): array {
            try {
                $this->domains->lockActiveDomainPathForMutation($domainId);
            } catch (NotFoundHttpException) {
                return ['outcome' => 'not_found'];
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return ['outcome' => 'not_found'];
            }

            if (!$this->canManage($actor, $domain)) {
                return ['outcome' => 'forbidden'];
            }

            $domain->fill($attributes);
            $domain->save();

            return ['outcome' => 'updated', 'domain' => $domain->fresh()];
        }, 3);
    }
}
