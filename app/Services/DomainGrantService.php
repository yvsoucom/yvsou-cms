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
            // Lock the domain row so concurrent grant inserts are serialized.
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

            if ($type === 'user' && $userId !== null) {
                DomainGrantUser::query()->firstOrCreate([
                    'domainid' => $domainId,
                    'userid' => $userId,
                ]);

                return ['outcome' => 'saved'];
            }

            if ($type === 'group' && $groupId !== null) {
                if (!$this->domains->isActiveDomainPath($groupId)) {
                    return ['outcome' => 'grant_target_not_found'];
                }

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
