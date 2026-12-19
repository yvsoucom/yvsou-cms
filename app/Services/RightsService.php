<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 * 
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */


namespace App\Services;

use App\Models\DomainPost;

/**
 * Backward-compatible adapter for legacy callers.
 * New application code should depend directly on PostAccessService or
 * AttachmentAccessService and pass the actor explicitly.
 */
class RightsService
{
    /**
     * Encode the four supported domain permissions into the legacy bitmask.
     * Unknown keys are ignored by callers through request validation.
     *
     * @param array{showdir: int|bool, addchild: int|bool, read: int|bool, write: int|bool} $permissions
     */
    public function encodePermissions(array $permissions): int
    {
        return ((int) ($permissions['write'] ?? 0) << 3)
            | ((int) ($permissions['read'] ?? 0) << 2)
            | ((int) ($permissions['addchild'] ?? 0) << 1)
            | (int) ($permissions['showdir'] ?? 0);
    }

    public function checkPermition($right, $type): bool
    {
        if (!is_numeric($right)) {
            return false;
        }

        $bit = match ($type) {
            'SHOWDIR' => 0,
            'ADDSUB' => 1,
            'READDIR' => 2,
            'WRITEDIR' => 3,
            default => null,
        };

        return $bit !== null && (((int) $right >> $bit) & 1) === 1;
    }

    public function checkRightPermission(string $groupId, string $type): bool
    {
        return app(PostAccessService::class)->canAccessDomainRight(
            auth()->user(),
            $groupId,
            $type,
        );
    }

    public function checkCommentRightPermission(int $postId, string $groupId, string $type): bool
    {
        $post = DomainPost::query()->find($postId);

        return $post !== null && app(PostAccessService::class)->canCommentInDomain(
            auth()->user(),
            $post,
            $groupId,
            $type,
        );
    }

    public function checkFileAccess(string $groupId, string $postId): bool
    {
        if (!ctype_digit($postId)) {
            return false;
        }

        $post = DomainPost::query()->find((int) $postId);

        return $post !== null && app(PostAccessService::class)->canReadInDomain(
            auth()->user(),
            $post,
            $groupId,
        );
    }

    public function getUploadOwnerId(string $filename): ?int
    {
        return app(AttachmentAccessService::class)->getUploadOwnerId($filename);
    }

    public function attachfileAccess(string $filename, string $groupId, string $postId): bool
    {
        return app(AttachmentAccessService::class)->canAccess(
            auth()->user(),
            $filename,
            $groupId,
            $postId,
        );
    }
}
