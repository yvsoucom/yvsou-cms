<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainComment;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Shared comment lifecycle operations for the Web UI and REST API.
 *
 * All writes serialize on the owning post row. This is the same lock used by
 * post edits, restores and permanent deletion, so comments cannot be attached
 * to a deleted post or assigned a revision that was not yet committed.
 */
final class PostCommentService
{
    public function __construct(private readonly PostAccessService $access)
    {
    }

    public function create(
        User $actor,
        int $postId,
        string $content,
        ?int $parentId = null,
        ?string $groupId = null,
        ?string $ip = null,
    ): DomainComment {
        return DB::transaction(function () use ($actor, $postId, $content, $parentId, $groupId, $ip): DomainComment {
            $lockedGroupIds = $this->lockActiveAssociations($postId, $groupId);
            $post = app(PostMutationService::class)->lockPost($postId);

            $parentId = (int) ($parentId ?? 0);
            if ($parentId > 0) {
                abort_unless(
                    DomainComment::query()->whereKey($parentId)->where('postid', $postId)->exists(),
                    422,
                    'Parent comment must belong to the same post'
                );
            }

            $hasActiveAssociation = DomainPostId::query()
                ->where('postid', $postId)
                ->where('isTrash', false)
                ->whereIn('groupid', $lockedGroupIds)
                ->exists();
            abort_unless($hasActiveAssociation, 404, 'The post has no active domain association.');

            $allowed = $groupId === null
                ? $this->access->canComment($actor, $post)
                : $this->access->canCommentInDomain($actor, $post, $groupId);
            abort_unless($allowed, 403, 'You do not have permission to comment on this post.');

            $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
            $lastVersion = (int) (DB::table('post_reversions')->where('postid', $postId)->max('version') ?? 0);

            return DomainComment::query()->create([
                'postid' => $postId,
                'comment_ip' => $ip ?? '0.0.0.0',
                'comment_date' => now(),
                'comment_content' => $purifier->purify($content),
                'comment_parent' => $parentId,
                'userid' => (int) $actor->id,
                'post_version' => $lastVersion,
                'comment_approved' => DomainComment::STATUS_PENDING,
            ]);
        }, 3);
    }

    public function update(User $actor, int $commentId, array $payload): DomainComment
    {
        return DB::transaction(function () use ($actor, $commentId, $payload): DomainComment {
            $comment = DomainComment::query()->findOrFail($commentId);
            $lockedGroupIds = $this->lockActiveAssociations((int) $comment->postid);
            $post = app(PostMutationService::class)->lockPost((int) $comment->postid);
            abort_unless(
                DomainPostId::query()->where('postid', $post->id)->where('isTrash', false)
                    ->whereIn('groupid', $lockedGroupIds)->exists(),
                404,
                'The post has no active domain association.'
            );
            abort_if((int) $post->post_status === 2, 409, 'Comments on a trashed post cannot be changed.');

            $comment = DomainComment::query()->whereKey($commentId)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManageComment($actor, $comment), 403, 'Forbidden.');
            abort_unless($payload !== [], 422, 'At least one field must be provided.');

            if (array_key_exists('comment_parent', $payload)) {
                $parentId = (int) $payload['comment_parent'];
                if ($parentId > 0) {
                    abort_unless(
                        DomainComment::query()->whereKey($parentId)->where('postid', $comment->postid)->exists(),
                        422,
                        'Parent comment must belong to the same post'
                    );
                    $this->assertParentDoesNotCreateCycle((int) $comment->id, (int) $comment->postid, $parentId);
                }
            }

            if (array_key_exists('comment_content', $payload)) {
                $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
                $payload['comment_content'] = $purifier->purify((string) $payload['comment_content']);
            }

            $comment->fill($payload);
            $comment->save();

            return $comment->fresh();
        }, 3);
    }

    public function delete(User $actor, int $commentId): void
    {
        DB::transaction(function () use ($actor, $commentId): void {
            $comment = DomainComment::query()->findOrFail($commentId);
            $lockedGroupIds = $this->lockActiveAssociations((int) $comment->postid);
            $post = app(PostMutationService::class)->lockPost((int) $comment->postid);
            abort_unless(
                DomainPostId::query()->where('postid', $post->id)->where('isTrash', false)
                    ->whereIn('groupid', $lockedGroupIds)->exists(),
                404,
                'The post has no active domain association.'
            );
            abort_if((int) $post->post_status === 2, 409, 'Comments on a trashed post cannot be changed.');

            $comment = DomainComment::query()->whereKey($commentId)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManageComment($actor, $comment), 403, 'Forbidden.');
            $comment->delete();
        }, 3);
    }

    public function moderate(User $actor, ?string $groupId, int $postId, int $commentId, int $status): DomainComment
    {
        abort_unless(in_array($status, [DomainComment::STATUS_APPROVED, DomainComment::STATUS_REJECTED], true), 422);

        return DB::transaction(function () use ($actor, $groupId, $postId, $commentId, $status): DomainComment {
            $lockedGroupIds = $this->lockActiveAssociations($postId, $groupId);
            $post = app(PostMutationService::class)->lockPost($postId);
            $hasActiveAssociation = DomainPostId::query()
                ->where('postid', $postId)
                ->where('isTrash', false)
                ->whereIn('groupid', $lockedGroupIds)
                ->exists();
            abort_unless($hasActiveAssociation, 404, 'The post has no active domain association.');
            abort_unless($this->access->canManagePost($actor, $post), 403);
            abort_if((int) $post->post_status === 2, 409, 'Comments on a trashed post cannot be moderated.');

            $comment = DomainComment::query()
                ->whereKey($commentId)
                ->where('postid', $postId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $comment->comment_approved === DomainComment::STATUS_PENDING,
                409,
                'Only pending comments can be moderated.'
            );

            $comment->comment_approved = $status;
            $comment->save();

            return $comment->fresh();
        }, 3);
    }

    /**
     * Reject reparenting a comment beneath one of its own descendants.
     *
     * All comment mutations for a post serialize on the post row, so this
     * ancestry snapshot cannot race another comment-parent update.
     */
    private function assertParentDoesNotCreateCycle(int $commentId, int $postId, int $parentId): void
    {
        $parents = DomainComment::query()
            ->where('postid', $postId)
            ->pluck('comment_parent', 'id');

        $ancestorId = $parentId;
        $visited = [];

        while ($ancestorId > 0 && !isset($visited[$ancestorId])) {
            abort_unless(
                $ancestorId !== $commentId,
                422,
                'A comment cannot be nested beneath its own descendant'
            );

            $visited[$ancestorId] = true;
            $ancestorId = (int) ($parents[$ancestorId] ?? 0);
        }
    }

    private function canManageComment(User $actor, DomainComment $comment): bool
    {
        return (int) $comment->userid === (int) $actor->id
            || $actor->canManagePaper((int) $comment->postid);
    }

    /**
     * Lock every eligible domain path before locking the post. This serializes
     * comment mutations with domain trash and subtree deletion, using the
     * shared domain -> post -> association lock order.
     *
     * @return list<string>
     */
    private function lockActiveAssociations(int $postId, ?string $groupId = null): array
    {
        $query = DomainPostId::query()
            ->where('postid', $postId)
            ->where('isTrash', false);

        if ($groupId !== null) {
            $query->where('groupid', $groupId);
        }

        $groupIds = $query->orderBy('groupid')
            ->pluck('groupid')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $lockedGroupIds = [];
        foreach ($groupIds as $candidateGroupId) {
            try {
                app(DomainService::class)->lockActiveDomainPathForMutation($candidateGroupId);
                $lockedGroupIds[] = $candidateGroupId;
            } catch (\\Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException) {
                // A stale/inactive path cannot authorize a comment mutation.
            }
        }

        abort_unless($lockedGroupIds !== [], 404, 'The post has no active domain association.');

        return $lockedGroupIds;
    }

    private function activeAssociation(int $postId, string $groupId): bool
    {
        return DomainPostId::query()
            ->where('postid', $postId)
            ->where('groupid', $groupId)
            ->where('isTrash', false)
            ->exists();
    }
}
