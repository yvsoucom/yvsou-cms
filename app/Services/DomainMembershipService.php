<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared, transport-neutral domain membership workflows.
 *
 * Callers supply the actor explicitly. HTTP response mapping remains in the
 * Web/API controllers; membership state transitions live here.
 */
final class DomainMembershipService
{
    public function __construct(
        private readonly DomainService $domains,
        private readonly DomainAdministrationService $administration,
    )
    {
    }

    /**
     * @return array{outcome: string, members?: LengthAwarePaginator}
     */
    public function members(User $actor, string $domainId): array
    {
        $domain = $this->activeDomain($domainId);
        if (!$domain) {
            return ['outcome' => 'domain_not_found'];
        }
        if (!$this->administration->canManage($actor, $domain)) {
            return ['outcome' => 'forbidden'];
        }

        return [
            'outcome' => 'ok',
            'members' => DB::table('domain_names')
                ->join('users', 'domain_names.userid', '=', 'users.id')
                ->where('domain_names.domainid', $domainId)
                ->where('domain_names.checked', 0)
                ->select([
                    'users.id',
                    'users.name',
                    'users.alias_name',
                    'domain_names.name4group',
                ])->orderBy('users.id')->paginate(50),
        ];
    }

    /**
     * @return array{outcome: string, requests?: LengthAwarePaginator}
     */
    public function requests(User $actor, string $domainId): array
    {
        $domain = $this->activeDomain($domainId);
        if (!$domain) {
            return ['outcome' => 'domain_not_found'];
        }
        if (!$this->administration->canManage($actor, $domain)) {
            return ['outcome' => 'forbidden'];
        }

        return [
            'outcome' => 'ok',
            'requests' => DB::table('domain_names')
                ->join('users', 'domain_names.userid', '=', 'users.id')
                ->where('domain_names.domainid', $domainId)
                ->where('domain_names.checked', 2)
                ->select([
                    'users.id',
                    'users.name',
                    'users.alias_name',
                    'domain_names.name4group',
                ])->orderBy('users.id')->paginate(50),
        ];
    }

    public function status(User $actor, string $domainId): ?int
    {
        if (!$this->activeDomain($domainId)) {
            return null;
        }

        $status = DomainName::query()
            ->where('domainid', $domainId)
            ->where('userid', (int) $actor->id)
            ->value('checked');

        return $status === null ? -1 : (int) $status;
    }

    /**
     * @return array{outcome: 'domain_not_found'|'blocked'|'existing'|'created', status?: int}
     */
    public function join(User $actor, string $domainId): array
    {
        return DB::transaction(function () use ($actor, $domainId): array {
            try {
                // Membership creation must serialize with ancestor trash and
                // subtree deletion, not just lock the leaf domain row.
                $this->domains->lockActiveDomainPathForMutation($domainId);
            } catch (NotFoundHttpException) {
                return ['outcome' => 'domain_not_found'];
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return ['outcome' => 'domain_not_found'];
            }

            $existing = DomainName::query()
                ->where('domainid', $domainId)
                ->where('userid', (int) $actor->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ((int) $existing->checked === 1) {
                    return ['outcome' => 'blocked'];
                }

                return ['outcome' => 'existing', 'status' => (int) $existing->checked];
            }

            $status = (bool) $domain->bHide ? 2 : 0;
            DomainName::query()->create([
                'domainid' => $domainId,
                'userid' => (int) $actor->id,
                'checked' => $status,
                'name4group' => (string) ($actor->alias_name ?: $actor->name),
            ]);

            return ['outcome' => 'created', 'status' => $status];
        });
    }

    /**
     * @return 'domain_not_found'|'membership_not_found'|'blocked'|'left'
     */
    public function leave(User $actor, string $domainId): string
    {
        return DB::transaction(function () use ($actor, $domainId): string {
            try {
                // Use the same root-to-leaf path lock order as join, approval,
                // removal, trash, and permanent subtree deletion.
                $this->domains->lockActiveDomainPathForMutation($domainId);
            } catch (NotFoundHttpException) {
                return 'domain_not_found';
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return 'domain_not_found';
            }

            $membership = DomainName::query()
                ->where('domainid', $domainId)
                ->where('userid', (int) $actor->id)
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                return 'membership_not_found';
            }

            if ((int) $membership->checked === 1) {
                return 'blocked';
            }

            $membership->delete();

            return 'left';
        });
    }

    /**
     * Approve only pending requests; active and blocked rows are untouched.
     * The caller is responsible for transport-level manager authorization.
     */
    public function approvePending(User $actor, string $domainId, array $userIds): int
    {
        return DB::transaction(function () use ($actor, $domainId, $userIds): int {
            try {
                // Lock the complete path root-to-leaf before checking current
                // ownership. This matches domain trash/deletion lock ordering.
                $this->domains->lockActiveDomainPathForMutation($domainId);
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                return 0;
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return 0;
            }

            abort_unless($this->administration->canManage($actor, $domain), 403, 'Forbidden');

            $pendingIds = DomainName::query()
                ->where('domainid', $domainId)
                ->where('checked', 2)
                ->whereIn('userid', array_map('intval', $userIds))
                ->lockForUpdate()
                ->pluck('userid');

            if ($pendingIds->isEmpty()) {
                return 0;
            }

            return DomainName::query()
                ->where('domainid', $domainId)
                ->where('checked', 2)
                ->whereIn('userid', $pendingIds)
                ->update(['checked' => 0]);
        });
    }

    /**
     * @return 'domain_not_found'|'owner'|'membership_not_found'|'removed'
     */
    public function remove(User $actor, string $domainId, int $userId): string
    {
        return DB::transaction(function () use ($actor, $domainId, $userId): string {
            try {
                // Lock the complete path root-to-leaf before checking current
                // ownership. This matches domain trash/deletion lock ordering.
                $this->domains->lockActiveDomainPathForMutation($domainId);
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                return 'domain_not_found';
            }

            $domain = DomainManager::query()
                ->where('domainid', $domainId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null) {
                return 'domain_not_found';
            }
            if (!$this->administration->canManage($actor, $domain)) {
                return 'forbidden';
            }

            if ((int) $domain->userid === $userId) {
                return 'owner';
            }

            $membership = DomainName::query()
                ->where('domainid', $domainId)
                ->where('userid', $userId)
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                return 'membership_not_found';
            }

            $membership->delete();

            return 'removed';
        });
    }

    private function activeDomain(string $domainId): ?DomainManager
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
}
