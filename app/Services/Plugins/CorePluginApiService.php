<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use App\Contracts\Plugins\CorePluginApi;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\User;
use App\Services\DomainService;
use App\Services\PostAccessService;
use Illuminate\Support\Facades\Auth;

/**
 * Narrow, read-only plugin API. All authorization is performed by Core.
 */
final class CorePluginApiService implements CorePluginApi
{
    public function __construct(
        private readonly PostAccessService $postAccess,
        private readonly DomainService $domains,
    ) {
    }

    public function currentUser(): ?array
    {
        $actor = Auth::user();

        if (!$actor instanceof User) {
            return null;
        }

        return [
            'id' => (int) $actor->id,
            'display_name' => $this->displayName($actor),
            'email' => (string) $actor->email,
        ];
    }

    public function publicUserProfile(int $userId): ?array
    {
        if ($userId < 1) {
            return null;
        }

        $user = User::query()->select(['id', 'name', 'alias_name'])->find($userId);

        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'display_name' => $this->displayName($user),
        ];
    }

    public function readablePost(int $postId): ?array
    {
        if ($postId < 1) {
            return null;
        }

        $post = DomainPost::query()
            ->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status'])
            ->find($postId);

        if ($post === null || !$this->postAccess->canRead(Auth::user() instanceof User ? Auth::user() : null, $post)) {
            return null;
        }

        return [
            'id' => (int) $post->id,
            'title' => (string) $post->post_title,
            'content' => (string) $post->post_content,
            'published_at' => $post->post_date?->toISOString(),
            'updated_at' => $post->updated_at?->toISOString(),
            'status' => (int) $post->post_status,
        ];
    }

    public function visibleDomain(string $domainId): ?array
    {
        $domainId = trim($domainId);
        if ($domainId === '' || !$this->domains->isActiveDomainPath($domainId)) {
            return null;
        }

        $actor = Auth::user();
        $actor = $actor instanceof User ? $actor : null;

        if (!$this->postAccess->canAccessDomainRight($actor, $domainId, 'SHOWDIR')) {
            return null;
        }

        return ['domain_id' => $domainId];
    }

    public function canWriteDomain(string $domainId): bool
    {
        $domainId = trim($domainId);
        if ($domainId === '') {
            return false;
        }

        $actor = Auth::user();
        $actor = $actor instanceof User ? $actor : null;

        return $actor !== null && $this->postAccess->canWriteToDomain($actor, $domainId);
    }

    private function displayName(User $user): string
    {
        $alias = trim((string) $user->alias_name);

        return $alias !== '' ? $alias : (string) $user->name;
    }
}
