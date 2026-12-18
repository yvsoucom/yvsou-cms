<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Services;

use App\\Models\\User;
use Illuminate\\Support\\Facades\\DB;

/**
 * Serialized post moderation-state transitions shared by Web and API callers.
 */
final class PostModerationService
{
    public function __construct(
        private readonly PostAccessService $access,
        private readonly PostMutationService $mutations,
    ) {
    }

    /**
     * Move an active post between published and review states.
     *
     * The post row is the serialization point shared with edits, trash,
     * association changes, and permanent deletion. The exact active mapping
     * is checked only after that lock has been acquired.
     */
    public function setAuditStatus(User $actor, int $postId, string $groupId, bool $audited): void
    {
        DB::transaction(function () use ($actor, $postId, $groupId, $audited): void {
            $post = $this->mutations->lockPost($postId);

            abort_unless($this->access->canManagePost($actor, $post), 403, 'No permission to manage this post.');
            abort_if((int) $post->post_status === 2, 409, 'A trashed post cannot change audit status.');

            $this->mutations->lockAssociation($postId, $groupId, false);

            $post->post_status = $audited ? 1 : 0;
            $post->save();
        }, 3);
    }
}
