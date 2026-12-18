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

final class PostDomainAssociationService
{
    /**
     * Copy a post association while serializing competing operations on its source.
     */
    public function copy(int $postId, string $sourceGroup, string $destinationGroup, int $userId, int $language): void
    {
        DB::transaction(function () use ($postId, $sourceGroup, $destinationGroup, $userId, $language): void {
            $this->lockDomainPaths($sourceGroup, $destinationGroup);
            $this->lockPost($postId);

            $source = DomainPostId::query()
                ->where('postid', $postId)
                ->where('groupid', $sourceGroup)
                ->where('isTrash', false)
                ->lockForUpdate()
                ->first();

            abort_unless($source, 404, 'The source post association no longer exists.');
            abort_unless($destinationGroup !== $sourceGroup, 409, 'The destination group must differ from the source group.');

            $exists = DomainPostId::query()
                ->where('postid', $postId)
                ->where('groupid', $destinationGroup)
                ->exists();

            abort_unless(!$exists, 409, 'The post already exists in the destination group.');

            DomainPostId::query()->create([
                'postid' => $postId,
                'groupid' => $destinationGroup,
                'guserid' => $userId,
                'lang' => $language,
            ]);
        }, 3);
    }

    /**
     * Move a post association while serializing competing operations on its source.
     */
    public function move(int $postId, string $sourceGroup, string $destinationGroup): void
    {
        DB::transaction(function () use ($postId, $sourceGroup, $destinationGroup): void {
            $this->lockDomainPaths($sourceGroup, $destinationGroup);
            $this->lockPost($postId);

            $source = DomainPostId::query()
                ->where('postid', $postId)
                ->where('groupid', $sourceGroup)
                ->where('isTrash', false)
                ->lockForUpdate()
                ->first();

            abort_unless($source, 404, 'The source post association no longer exists.');
            abort_unless($destinationGroup !== $sourceGroup, 409, 'The destination group must differ from the source group.');

            $exists = DomainPostId::query()
                ->where('postid', $postId)
                ->where('groupid', $destinationGroup)
                ->exists();

            abort_unless(!$exists, 409, 'The post already exists in the destination group.');

            $source->groupid = $destinationGroup;
            $source->save();
        }, 3);
    }
    /**
     * Acquire domain-path locks before the post lock. Permanent subtree
     * deletion uses the same domain -> post -> association lock order.
     */
    private function lockDomainPaths(string ...$groupIds): void
    {
        $groupIds = array_values(array_unique($groupIds));
        sort($groupIds, SORT_STRING);
        $domains = app(DomainService::class);

        foreach ($groupIds as $groupId) {
            $domains->lockActiveDomainPathForMutation($groupId);
        }
    }

    /**
     * Shared serialization point for all association mutations and deletion.
     */
    private function lockPost(int $postId): DomainPost
    {
        return DomainPost::query()->whereKey($postId)->lockForUpdate()->firstOrFail();
    }
}
