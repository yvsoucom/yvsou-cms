<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Services;

use App\\Models\\DomainPost;

/**
 * Backward-compatible adapter for API controllers.
 *
 * New application services should depend on PostAccessService directly and
 * pass the actor explicitly rather than relying on the current HTTP guard.
 */
final class ApiPostAccessService
{
    public function __construct(private readonly PostAccessService $access)
    {
    }

    public function canWriteToDomain(string $groupId): bool
    {
        return $this->access->canWriteToDomain(auth()->user(), $groupId);
    }

    public function canRead(DomainPost $post): bool
    {
        return $this->access->canRead(auth()->user(), $post);
    }

    public function canComment(DomainPost $post): bool
    {
        return $this->access->canComment(auth()->user(), $post);
    }
}
