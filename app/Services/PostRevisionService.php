<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Services;

use App\\Models\\DomainPostId;
use App\\Models\\PostReversion;
use App\\Models\\User;
use Illuminate\\Support\\Facades\\DB;

/**
 * Shared, transaction-safe post revision restoration.
 */
final class PostRevisionService
{
    public function __construct(
        private readonly PostAccessService $access,
        private readonly PostMutationService $mutations,
        private readonly DomainService $domains,
        private readonly ReversionService $reversions,
    ) {
    }

    public function restore(User $actor, int $postId, int $revisionId): void
    {
        DB::transaction(function () use ($actor, $postId, $revisionId): void {
            // Lock the post before reading the revision sequence. This is the
            // serialization point shared with edits and permanent deletion.
            $post = $this->mutations->lockPost($postId);
            abort_unless($this->access->canManagePost($actor, $post), 403);

            $activeGroupIds = DomainPostId::query()
                ->where('postid', $postId)
                ->where('isTrash', false)
                ->orderBy('groupid')
                ->pluck('groupid');

            $hasActiveDomain = false;
            foreach ($activeGroupIds as $groupId) {
                if ($this->domains->isActiveDomainPath((string) $groupId)) {
                    $hasActiveDomain = true;
                    break;
                }
            }

            abort_unless($hasActiveDomain, 409, 'A post without an active domain association cannot restore a revision.');
            abort_if((int) $post->post_status === 2, 409, 'A post in the legacy non-public workflow state cannot restore a revision.');

            $revision = PostReversion::query()
                ->whereKey($revisionId)
                ->where('postid', $postId)
                ->firstOrFail();

            $content = $this->reversions->reconstructHtmlPostVersion($postId, (int) $revision->version);
            $oldContent = (string) $post->post_content;
            $restoreDiff = $oldContent === $content
                ? null
                : $this->reversions->generateCompareJson($oldContent, $content);

            $lastVersion = (int) (PostReversion::query()
                ->where('postid', $postId)
                ->max('version') ?? 0);

            PostReversion::query()->create([
                'postid' => $postId,
                'userid' => (int) $actor->id,
                'post_title' => $post->post_title,
                'version' => $lastVersion + 1,
                'base_content' => $restoreDiff === null ? $oldContent : null,
                'diff' => $restoreDiff,
                'ip' => $post->ip,
                'updated_at' => now(),
                'md5code' => $post->md5code,
            ]);

            $post->update([
                'post_title' => $revision->post_title,
                'post_content' => $content,
                'revised_author' => (int) $actor->id,
                'ip' => $revision->ip,
                'updated_at' => now(),
                'md5code' => $revision->md5code,
            ]);
        }, 3);
    }
}
