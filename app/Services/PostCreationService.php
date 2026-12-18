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

/**
 * Shared transactional post creation for Web and API transports.
 *
 * Controllers validate transport-specific request shapes and may normalize
 * URLs for their editor. This service owns domain authorization, sanitization,
 * post persistence, and the post/domain association.
 */
final class PostCreationService
{
    public function __construct(
        private readonly PostAccessService $access,
        private readonly DomainService $domains,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes Optional supported post metadata:
     *        rights, comment_rights, canzip and local_file.
     */
    public function create(
        User $actor,
        string $groupId,
        string $title,
        string $content,
        array $attributes = [],
        ?string $ip = null,
    ): DomainPost {
        return DB::transaction(function () use ($actor, $groupId, $title, $content, $attributes, $ip): DomainPost {
            $this->domains->lockActiveDomainPathForMutation($groupId);
            abort_unless(
                $this->access->canWriteToDomain($actor, $groupId),
                403,
                'You do not have permission to create posts in this domain.'
            );

            $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
            $cleanTitle = $purifier->purify($title);
            $cleanContent = $purifier->purify($content);
            $now = now();

            $postAttributes = [
                'post_title' => $cleanTitle,
                'post_content' => $cleanContent,
                'post_author' => (int) $actor->id,
                'revised_author' => (int) $actor->id,
                'post_date' => $now,
                'updated_at' => $now,
                'post_status' => 0,
                'ip' => $ip ?? '0.0.0.0',
                'md5code' => md5($cleanContent),
            ];

            foreach (['rights', 'comment_rights', 'canzip', 'local_file'] as $key) {
                if (array_key_exists($key, $attributes)) {
                    $postAttributes[$key] = $attributes[$key];
                }
            }

            $post = DomainPost::query()->create($postAttributes);

            DomainPostId::query()->create([
                'postid' => $post->id,
                'groupid' => $groupId,
                'lang' => (int) app(LocaleService::class)->getcurlang(),
                'guserid' => (int) $actor->id,
                'gDate' => $now,
                'isTrash' => false,
            ]);

            return $post;
        }, 3);
    }
}
