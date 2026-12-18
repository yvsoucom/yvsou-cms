<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Services;

use App\\Models\\DomainPost;
use App\\Models\\DomainPostId;
use App\\Models\\DomainUploadAttach;
use App\\Models\\User;

/**
 * Shared authorization for registered private attachments.
 */
final class AttachmentAccessService
{
    public function __construct(
        private readonly PostAccessService $postAccess,
        private readonly DomainService $domains,
    ) {
    }

    /**
     * Resolve ownership by the exact registered storage path, never basename.
     */
    public function getUploadOwnerId(string $filename): ?int
    {
        $path = parse_url($filename, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $relativePath = ltrim(str_replace('\\\\', '/', $path), '/');
        if (str_starts_with($relativePath, 'protected/')) {
            $relativePath = substr($relativePath, strlen('protected/'));
        }

        if (
            $relativePath === ''
            || str_contains($relativePath, chr(0))
            || in_array('..', explode('/', $relativePath), true)
            || in_array('.', explode('/', $relativePath), true)
        ) {
            return null;
        }

        $record = DomainUploadAttach::query()
            ->where('realfilename', $relativePath)
            ->first();

        return $record?->userid;
    }

    /**
     * A registered attachment can be opened by its uploader or by a reader of
     * the exact active post/domain association through which it is shared.
     */
    public function canAccess(?User $actor, string $filename, string $groupId, string $postId): bool
    {
        $hasPostContext = $groupId !== '0' || $postId !== '0';

        if ($hasPostContext && (
            !ctype_digit($postId)
            || !DomainPostId::query()
                ->where('postid', (int) $postId)
                ->where('groupid', $groupId)
                ->where('isTrash', false)
                ->exists()
            || !$this->domains->isActiveDomainPath($groupId)
        )) {
            return false;
        }

        $ownerId = $this->getUploadOwnerId($filename);
        if ($ownerId === null) {
            return false;
        }

        if ($actor !== null && (int) $ownerId === (int) $actor->id) {
            return true;
        }

        if (!$hasPostContext) {
            return false;
        }

        $post = DomainPost::query()->find((int) $postId);

        return $post !== null
            && $this->postAccess->canReadInDomain($actor, $post, $groupId);
    }
}
