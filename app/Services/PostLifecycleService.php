<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\Booking;
use App\Models\DomainComment;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\PostReversion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Transport-neutral lifecycle operations for a post's domain associations.
 *
 * A post is visible through its associations; trashing one association must
 * never mutate the shared post workflow status. A post is physically removed
 * only when its final association is removed. Booking rows are retained as
 * transaction history, so they prevent physical post deletion.
 */
final class PostLifecycleService
{
    public function __construct(
        private readonly PostAccessService $access,
        private readonly PostMutationService $mutation,
    ) {
    }

    public function trash(User $actor, int $postId, string $groupId): void
    {
        DB::transaction(function () use ($actor, $postId, $groupId): void {
            $post = $this->mutation->lockPost($postId);
            $this->authorize($actor, $post);
            $association = $this->mutation->lockAssociation($postId, $groupId);
            $association->isTrash = true;
            $association->save();
        }, 3);
    }

    public function restore(User $actor, int $postId, string $groupId): void
    {
        DB::transaction(function () use ($actor, $postId, $groupId): void {
            $post = $this->mutation->lockPost($postId);
            $this->authorize($actor, $post);
            $association = $this->mutation->lockAssociation($postId, $groupId);
            $association->isTrash = false;
            $association->save();
        }, 3);
    }

    /**
     * Permanently remove one already-trashed association. If it is the last
     * association, remove the post and content dependents in the same
     * transaction. Booking history blocks that final deletion.
     */
    public function removeTrashedAssociation(User $actor, int $postId, string $groupId): bool
    {
        return DB::transaction(function () use ($actor, $postId, $groupId): bool {
            $post = $this->mutation->lockPost($postId);
            $this->authorize($actor, $post);
            $association = $this->mutation->lockAssociation($postId, $groupId);
            abort_if(!$association->isTrash, 409, 'A post association must be trashed before permanent deletion.');

            $associationCount = DomainPostId::query()
                ->where('postid', $postId)
                ->count();

            if ($associationCount > 1) {
                $association->delete();
                return false;
            }

            // Bookings are durable request/transaction history. Do not let
            // the bookings.post_id cascade silently erase that history.
            abort_if(
                Booking::query()->where('post_id', $postId)->exists(),
                409,
                'This post has booking history and cannot be permanently deleted.'
            );

            DomainComment::query()->where('postid', $postId)->delete();
            PostReversion::query()->where('postid', $postId)->delete();
            $association->delete();
            $post->delete();

            return true;
        }, 3);
    }

    private function authorize(User $actor, DomainPost $post): void
    {
        abort_unless($this->access->canManagePost($actor, $post), 403, 'No permission to manage this post.');
    }
}
