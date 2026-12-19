<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainPost;
use App\Models\DomainPostId;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Shared row-locking primitives for post and post/domain association mutations.
 *
 * Callers own the surrounding transaction and authorization policy. This
 * service standardizes the lock order and refuses accidental use outside a
 * transaction, keeping Web, API, comments, and domain cleanup consistent.
 */
final class PostMutationService
{
    public function lockPost(int $postId): DomainPost
    {
        $this->assertInTransaction();

        return DomainPost::query()
            ->whereKey($postId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function lockPostOrNull(int $postId): ?DomainPost
    {
        $this->assertInTransaction();

        return DomainPost::query()
            ->whereKey($postId)
            ->lockForUpdate()
            ->first();
    }

    public function lockAssociation(int $postId, string $groupId, ?bool $isTrash = null): DomainPostId
    {
        $this->assertInTransaction();

        $query = DomainPostId::query()
            ->where('postid', $postId)
            ->where('groupid', $groupId);

        if ($isTrash !== null) {
            $query->where('isTrash', $isTrash);
        }

        return $query->lockForUpdate()->firstOrFail();
    }

    /**
     * Lock an ordered set of post rows before removing their domain mappings.
     *
     * @param array<int, int> $postIds
     * @return array<int, int>
     */
    public function lockPosts(array $postIds): array
    {
        $this->assertInTransaction();
        $postIds = array_values(array_unique(array_map('intval', $postIds)));
        sort($postIds, SORT_NUMERIC);

        if ($postIds === []) {
            return [];
        }

        return DomainPost::query()
            ->whereIn('id', $postIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Post mutation row locks must be acquired inside a database transaction.');
        }
    }
}
