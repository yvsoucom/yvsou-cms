<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Contracts\Plugins;

/**
 * Supported read-only boundary for plugins accessing Core-owned records.
 *
 * Methods return allowlisted scalar data, never Eloquent models or query builders.
 * Actor identity is resolved by Core from the active authentication guard.
 */
interface CorePluginApi
{
    /** Return the authenticated actor's own safe account summary, or null for guests. */
    public function currentUser(): ?array;

    /** Return a public profile only; private account fields are never included. */
    public function publicUserProfile(int $userId): ?array;

    /** Return a post only when Core's shared authorization permits the current actor to read it. */
    public function readablePost(int $postId): ?array;

    /** Return a domain identifier only when Core permits the current actor to see it. */
    public function visibleDomain(string $domainId): ?array;

    /** Check whether the current actor may write to the specified domain. */
    public function canWriteDomain(string $domainId): bool;
}
