<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainGrantUser;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Transport-neutral authorization for post/domain operations.
 *
 * The actor is an explicit argument so authorization does not depend on the
 * current HTTP guard. A null actor represents a guest.
 */
final class PostAccessService
{
    public function __construct(private readonly DomainService $domains)
    {
    }

    /**
     * Shared post-management authority used by Web and API controllers.
     * Keep the legacy owner/admin policy in User::canManagePaper so both
     * transports honor the same configured administrator override.
     */
    public function canManagePost(?User $actor, DomainPost $post): bool
    {
        return $actor !== null && $actor->canManagePaper((int) $post->id);
    }

    public function canWriteToDomain(?User $actor, string $groupId): bool
    {
        if ($actor === null || !$this->domains->isActiveDomainPath($groupId)) {
            return false;
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        if ($domain === null || !$this->canSeeDomain($actor, $domain, $groupId)) {
            return false;
        }

        return $this->domainRight($actor, $domain, $groupId, 'WRITEDIR');
    }


    /**
     * Evaluate access to one exact post/domain association. Unlike canRead(),
     * this preserves the legacy Web behavior for review/archived post states.
     */
    public function canReadInDomain(?User $actor, DomainPost $post, string $groupId): bool
    {
        $this->ensureAuthorizationAttributes($post, ['rights']);
        if (!DomainPostId::query()
            ->where('postid', $post->id)
            ->where('groupid', $groupId)
            ->where('isTrash', false)
            ->exists()
            || !$this->domains->isActiveDomainPath($groupId)) {
            return false;
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        if ($domain === null || !$this->canSeeDomain($actor, $domain, $groupId, $post)) {
            return false;
        }

        if ($actor !== null && (
            $actor->isAuthorOfPost((string) $post->id)
            || (ConstantService::$adminHasAllRights && $actor->isAdmin())
        )) {
            return true;
        }

        return $this->fileRight($actor, $post, $groupId, 'READ')
            && $this->domainRight($actor, $domain, $groupId, 'READDIR');
    }

    public function canCommentInDomain(?User $actor, DomainPost $post, string $groupId, string $permission = 'WRITE'): bool
    {
        $this->ensureAuthorizationAttributes($post, ['rights', 'comment_rights', 'post_status']);
        if (!DomainPostId::query()
            ->where('postid', $post->id)
            ->where('groupid', $groupId)
            ->where('isTrash', false)
            ->exists()
            || !$this->domains->isActiveDomainPath($groupId)) {
            return false;
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        return $domain !== null
            && (int) $post->post_status === 0
            && $this->canReadInDomain($actor, $post, $groupId)
            && $this->commentRight($actor, $post, $groupId, $permission);
    }

    public function canAccessDomainRight(?User $actor, string $groupId, string $permission): bool
    {
        if (!$this->domains->isActiveDomainPath($groupId)) {
            return false;
        }

        $domain = DomainManager::query()
            ->where('domainid', $groupId)
            ->where('m_type', 'c')
            ->where('bTrash', false)
            ->first();

        return $domain !== null
            && $this->canSeeDomain($actor, $domain, $groupId)
            && $this->domainRight($actor, $domain, $groupId, $permission);
    }

    /**
     * Confirm that a post is attached to at least one active domain path.
     * When a group ID is supplied, validate that exact association.
     */
    public function hasActiveDomainAssociation(DomainPost $post, ?string $groupId = null): bool
    {
        $query = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false);

        if ($groupId !== null) {
            $query->where('groupid', $groupId);
        }

        foreach ($query->pluck('groupid') as $associatedGroupId) {
            if ($this->domains->isActiveDomainPath((string) $associatedGroupId)) {
                return true;
            }
        }

        return false;
    }

    public function canRead(?User $actor, DomainPost $post): bool
    {
        $this->ensureAuthorizationAttributes($post, ['rights', 'post_status']);
        $associations = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        foreach ($associations as $groupId) {
            $groupId = (string) $groupId;
            if (!$this->domains->isActiveDomainPath($groupId)) {
                continue;
            }

            $domain = DomainManager::query()
                ->where('domainid', $groupId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if ($domain === null || !$this->canSeeDomain($actor, $domain, $groupId, $post)) {
                continue;
            }

            // Preserve the established privileged/author override, but only
            // after validating the active post-domain association and path.
            if ($actor !== null && ($actor->isAuthorOfPost((string) $post->id) || (ConstantService::$adminHasAllRights && $actor->isAdmin()))) {
                return true;
            }

            if ((int) $post->post_status !== 0) {
                continue;
            }

            if (
                $this->fileRight($actor, $post, $groupId, 'READ')
                && $this->domainRight($actor, $domain, $groupId, 'READDIR')
            ) {
                return true;
            }
        }

        return false;
    }

    public function canComment(?User $actor, DomainPost $post): bool
    {
        $this->ensureAuthorizationAttributes($post, ['rights', 'comment_rights', 'post_status']);
        if ((int) $post->post_status !== 0 || !$this->canRead($actor, $post)) {
            return false;
        }

        $associations = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        foreach ($associations as $groupId) {
            $groupId = (string) $groupId;
            if (!$this->domains->isActiveDomainPath($groupId)) {
                continue;
            }

            $domain = DomainManager::query()
                ->where('domainid', $groupId)
                ->where('m_type', 'c')
                ->where('bTrash', false)
                ->first();

            if (
                $domain !== null
                && $this->canReadInDomain($actor, $post, $groupId)
                && $this->commentRight($actor, $post, $groupId)
            ) {
                return true;
            }
        }

        return false;
    }


    /**
     * Filter a page of posts using shared authorization while hydrating any
     * omitted permission columns in one query, rather than one query per post.
     *
     * @param Collection<int, DomainPost> $posts
     * @return Collection<int, DomainPost>
     */
    public function filterReadablePosts(?User $actor, Collection $posts): Collection
    {
        if ($posts->isEmpty()) {
            return $posts;
        }

        $missingIds = $posts
            ->filter(fn (DomainPost $post): bool => !$this->hasLoadedAttributes($post, ['rights', 'post_status']))
            ->map(fn (DomainPost $post): int => (int) $post->getKey())
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($missingIds->isNotEmpty()) {
            $rows = DomainPost::query()->select(['id', 'rights', 'post_status'])
                ->whereIn('id', $missingIds)->get()->keyBy('id');

            foreach ($posts as $post) {
                $row = $rows->get($post->getKey());
                if ($row === null) {
                    continue;
                }
                foreach (['rights', 'post_status'] as $attribute) {
                    if (!array_key_exists($attribute, $post->getAttributes())) {
                        $post->setAttribute($attribute, $row->getAttribute($attribute));
                    }
                }
            }
        }

        return $posts->filter(fn (DomainPost $post): bool => $this->canRead($actor, $post))->values();
    }

    /**
     * Load authorization-only fields for a single partially selected model.
     * Batch endpoints should use filterReadablePosts() to avoid N+1 queries.
     *
     * @param array<int, string> $attributes
     */
    private function ensureAuthorizationAttributes(DomainPost $post, array $attributes): void
    {
        $missing = array_values(array_filter(
            $attributes,
            fn (string $attribute): bool => !array_key_exists($attribute, $post->getAttributes())
        ));
        if ($missing === []) {
            return;
        }

        $row = DomainPost::query()->select(array_merge(['id'], $missing))
            ->whereKey($post->getKey())->first();
        if ($row === null) {
            return;
        }

        foreach ($missing as $attribute) {
            $post->setAttribute($attribute, $row->getAttribute($attribute));
        }
    }

    /**
     * @param array<int, string> $attributes
     */
    private function hasLoadedAttributes(DomainPost $post, array $attributes): bool
    {
        foreach ($attributes as $attribute) {
            if (!array_key_exists($attribute, $post->getAttributes())) {
                return false;
            }
        }
        return true;
    }

    private function canSeeDomain(?User $actor, DomainManager $domain, string $groupId, ?DomainPost $post = null): bool
    {
        if (!(bool) $domain->bHide) {
            return true;
        }

        if ($actor === null) {
            return false;
        }

        return $this->isMember($actor, $groupId)
            || $this->isGranted($actor, $groupId)
            || (int) $domain->userid === (int) $actor->id
            || ($post !== null && $actor->isAuthorOfPost((string) $post->id))
            || (ConstantService::$adminHasAllRights && $actor->isAdmin());
    }

    private function isMember(User $actor, string $groupId): bool
    {
        return DomainName::query()
            ->where('domainid', $groupId)
            ->where('userid', (int) $actor->id)
            ->where('checked', 0)
            ->exists();
    }

    private function isGranted(User $actor, string $groupId): bool
    {
        return DomainGrantUser::query()
            ->where('domainid', $groupId)
            ->where('userid', (int) $actor->id)
            ->exists()
            || $actor->isGrantUser($groupId)
            || $actor->withingrantgroup($groupId);
    }

    private function domainRight(?User $actor, DomainManager $domain, string $groupId, string $permission): bool
    {
        if ($actor === null) {
            return $this->hasDomainBit($domain->any_user_rights, $permission);
        }

        if (ConstantService::$adminHasAllRights && $actor->isAdmin()) {
            return true;
        }

        $sources = [
            ['owner_rights', $actor->isManageDomainOwner($groupId)],
            ['own_group_rights', $this->isMember($actor, $groupId)],
            ['grant_group_rights', $actor->withingrantgroup($groupId)],
            ['grant_user_rights', $actor->isGrantUser($groupId)],
            ['any_user_rights', true],
        ];

        foreach ($sources as [$column, $eligible]) {
            if ($eligible && $this->hasDomainBit($domain->{$column}, $permission)) {
                return true;
            }
        }

        return false;
    }

    private function hasDomainBit(mixed $rights, string $permission): bool
    {
        $bit = match ($permission) {
            'SHOWDIR' => 0,
            'ADDSUB' => 1,
            'READDIR' => 2,
            'WRITEDIR' => 3,
            default => null,
        };

        return $bit !== null && is_numeric($rights) && (((int) $rights >> $bit) & 1) === 1;
    }

    private function fileRight(?User $actor, DomainPost $post, string $groupId, string $permission): bool
    {
        $rights = trim((string) $post->rights);
        if (strlen($rights) < 5) {
            return false;
        }

        $checks = [
            [$rights[4], true],
            [$rights[0], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->isManageDomainOwner($groupId))
                : $actor->isManageDomainOwner($groupId))],
            [$rights[1], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $this->isMember($actor, $groupId))
                : $this->isMember($actor, $groupId))],
            [$rights[2], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->withingrantgroup($groupId))
                : $actor->withingrantgroup($groupId))],
            [$rights[3], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->isGrantUser($groupId))
                : $actor->isGrantUser($groupId))],
        ];

        foreach ($checks as [$value, $eligible]) {
            if ($eligible && $this->hasFileBit((string) $value, $permission)) {
                return true;
            }
        }

        return false;
    }

    private function commentRight(?User $actor, DomainPost $post, string $groupId, string $permission = 'WRITE'): bool
    {
        $rights = trim((string) $post->comment_rights);
        if (strlen($rights) < 5) {
            return false;
        }

        $checks = [
            [$rights[4], true],
            [$rights[0], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->isManageDomainOwner($groupId))
                : $actor->isManageDomainOwner($groupId))],
            [$rights[1], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $this->isMember($actor, $groupId))
                : $this->isMember($actor, $groupId))],
            [$rights[2], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->withingrantgroup($groupId))
                : $actor->withingrantgroup($groupId))],
            [$rights[3], $actor !== null && (ConstantService::$adminHasAllRights
                ? ($actor->isAdmin() || $actor->isGrantUser($groupId))
                : $actor->isGrantUser($groupId))],
        ];

        foreach ($checks as [$value, $eligible]) {
            if ($eligible && $this->hasFileBit((string) $value, $permission)) {
                return true;
            }
        }

        return false;
    }

    private function hasFileBit(string $value, string $permission): bool
    {
        $character = strtoupper($value);
        if (strlen($character) !== 1 || !ctype_xdigit($character)) {
            return false;
        }

        $number = hexdec($character);
        $bit = match ($permission) {
            'AUDIT' => 3,
            'READ' => 2,
            'WRITE' => 1,
            'EXECUTE' => 0,
            default => null,
        };

        return $bit !== null && (($number >> $bit) & 1) === 1;
    }
}
