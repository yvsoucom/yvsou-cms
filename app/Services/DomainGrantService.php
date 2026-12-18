<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainGrantGroup;
use App\Models\DomainGrantUser;
use App\Models\DomainManager;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared domain grant queries and mutations for all application interfaces.
 */
final class DomainGrantService
{
    public function __construct(
        private readonly DomainService $domains,
        private readonly DomainAdministrationService $administration,
    ) {
    }

    /**
     * @return array{outcome: string, users?: Collection, groups?: Collection}
     */
    public function list(?User $actor, string $domainId): array
    {
        $domain = $this->findActiveDomain($domainId);
        if ($domain === null) {
            return ['outcome' => 'domain_not_found'];
        }

        if (!$this->administration->canManage($actor, $domain)) {
            return ['outcome' => 'forbidden'];
        }

        return [
            'outcome' => 'ok',
            'users' => DomainGrantUser::query()->where('domainid', $domainId)->orderBy('id')->get(),
            'groups' => DomainGrantGroup::query()->where('domainid', $domainId)->orderBy('id')->get(),
        ];
    }

    /**
     * @return array{outcome: string}
     */
    public function create(
        ?User $actor,
        string $domainId,
        string $type,
        ?int $userId = null,
        ?string $groupId = null,
    ): array {
        return DB::transaction(function () use ($actor, $domainId, $type, $userId, $groupId): array {
            // A group grant references two independently managed domains.
            // Lock both complete paths in the same deterministic order so a
            // target cannot be deleted between validation and grant insertion,
            // and opposite-direction grants cannot invert the lock order.
            $domainIdsToLock = [$domainId];
            if ($type === 'group' && $groupId !== null) {
                $domainIdsToLock[] = $groupId;
            }
            $domainIdsToLock = array_values(array_unique($domainIdsToLock));
            sort($domainIdsToLock, SORT_STRING);

            foreach ($domainIdsToLock as $domainIdToLock) {
                try {
                    $this->domains->lockActiveDomainPathForMutation($domainIdToLock);
                } catch (NotFoundHttpException) {
                    return [
                        'outcome' => $domainIdToLock === $domainId
                            ? 'domain_not_found'
                            : 'grant_target_not_found',
                    ];
                }
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return ['outcome' => 'domain_not_found'];
            }

            if (!$this->administration->canManage($actor, $domain)) {
                return ['outcome' => 'forbidden'];
            }

            if ($type === 'user' && $userId !== null) {
                DomainGrantUser::query()->firstOrCreate([
                    'domainid' => $domainId,
                    'userid' => $userId,
                ]);

                return ['outcome' => 'saved'];
            }

            if ($type === 'group' && $groupId !== null) {
                // The target path is still locked from the ordered lock phase above.
                DomainGrantGroup::query()->firstOrCreate([
                    'domainid' => $domainId,
                    'grant_domain' => $groupId,
                ]);

                return ['outcome' => 'saved'];
            }

            return ['outcome' => 'invalid_grant'];
        });
    }

    /**
     * @return array{outcome: string}
     */
    public function delete(?User $actor, string $domainId, string $type, int $grantId): array
    {
        return DB::transaction(function () use ($actor, $domainId, $type, $grantId): array {
            // Match create(): serialize all grant mutations on the parent domain.
            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->lockForUpdate()
                ->first();

            if ($domain === null || !$this->domains->isActiveDomainPath($domainId)) {
                return ['outcome' => 'domain_not_found'];
            }

            if (!$this->administration->canManage($actor, $domain)) {
                return ['outcome' => 'forbidden'];
            }

            if (!in_array($type, ['user', 'group'], true)) {
                return ['outcome' => 'invalid_grant_type'];
            }

            $query = $type === 'user'
                ? DomainGrantUser::query()
                : DomainGrantGroup::query();

            $grant = $query->where('domainid', $domainId)
                ->whereKey($grantId)
                ->lockForUpdate()
                ->first();

            if ($grant === null) {
                return ['outcome' => 'grant_not_found'];
            }

            $grant->delete();

            return ['outcome' => 'deleted'];
        }, 3);
    }

    private function findActiveDomain(string $domainId): ?DomainManager
    {
        $domain = DomainManager::query()
            ->where('domainid', $domainId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        return $domain !== null && $this->domains->isActiveDomainPath($domainId)
            ? $domain
            : null;
    }
}
