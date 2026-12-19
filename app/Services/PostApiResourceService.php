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
use Illuminate\Support\Collection;

/**
 * Add active domain association metadata to API post collections.
 *
 * DomainPostId is a many-to-many association: a post may be visible in more
 * than one domain. Return all active IDs and a first-ID compatibility field.
 */
final class PostApiResourceService
{
    /**
     * @param Collection<int, DomainPost> $posts
     * @return Collection<int, DomainPost>
     */
    public function attachDomainIds(Collection $posts): Collection
    {
        if ($posts->isEmpty()) {
            return $posts;
        }

        $domainIdsByPost = DomainPostId::query()
            ->whereIn('postid', $posts->modelKeys())
            ->where('isTrash', false)
            ->orderBy('groupid')
            ->get(['postid', 'groupid'])
            ->groupBy('postid');

        $posts->each(function (DomainPost $post) use ($domainIdsByPost): void {
            $domainIds = ($domainIdsByPost->get((string) $post->getKey())
                ?? $domainIdsByPost->get($post->getKey())
                ?? collect())
                ->pluck('groupid')
                ->map(static fn ($id): string => (string) $id)
                ->values()
                ->all();

            $post->setAttribute('domain_ids', $domainIds);
            $post->setAttribute('domain_id', $domainIds[0] ?? null);
        });

        return $posts;
    }
}
