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
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PostDomainAssociationService
{
    public function __construct(private readonly PostAccessService $access)
    {
    }

    /**
     * Copy a post association while serializing competing operations on its source.
     */
    public function copy(int $postId, string $sourceGroup, string $destinationGroup, User $actor, int $language): void
    {
        DB::transaction(function () use ($postId, $sourceGroup, $destinationGroup, $actor, $language): void {
            $this->lockDomainPaths($sourceGroup, $destinationGroup);
            $post = $this->lockPost($postId);
            abort_unless($this->access->canManagePost($actor, $post), 403, 'No permission to manage this post.');
            abort_unless($this->access->canWriteToDomain($actor, $destinationGroup), 403, 'No write permission for the destination domain.');

            $source = app(PostMutationService::class)->lockAssociation($postId, $sourceGroup, false);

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
                'guserid' => (int) $actor->id,
                'lang' => $language,
            ]);
        }, 3);
    }

    /**
     * Move a post association while serializing competing operations on its source.
     */
    public function move(int $postId, string $sourceGroup, string $destinationGroup, User $actor): void
    {
        DB::transaction(function () use ($postId, $sourceGroup, $destinationGroup, $actor): void {
            $this->lockDomainPaths($sourceGroup, $destinationGroup);
            $post = $this->lockPost($postId);
            abort_unless($this->access->canManagePost($actor, $post), 403, 'No permission to manage this post.');
            abort_unless($this->access->canWriteToDomain($actor, $destinationGroup), 403, 'No write permission for the destination domain.');

            $source = app(PostMutationService::class)->lockAssociation($postId, $sourceGroup, false);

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
     * Change the language metadata on one existing post/domain association.
     * This uses the same post-first lock order as copy, move, and lifecycle
     * operations so a concurrent association removal cannot leave a stale write.
     */
    public function changeLanguage(int $postId, string $groupId, int $language, User $actor): void
    {
        DB::transaction(function () use ($postId, $groupId, $language, $actor): void {
            $post = $this->lockPost($postId);
            abort_unless($this->access->canManagePost($actor, $post), 403, 'No permission to manage this post.');

            $association = app(PostMutationService::class)->lockAssociation($postId, $groupId);
            $association->lang = $language;
            $association->save();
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
        return app(PostMutationService::class)->lockPost($postId);
    }
}
