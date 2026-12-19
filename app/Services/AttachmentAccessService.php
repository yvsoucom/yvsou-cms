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
use App\Models\DomainUploadAttach;
use App\Models\User;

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

        $relativePath = ltrim(str_replace('\\', '/', $path), '/');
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

        $post = null;
        if ($hasPostContext) {
            $post = DomainPost::query()->find((int) $postId);
            if ($post === null || !$this->isReferencedByPost($post, $filename)) {
                return false;
            }
        }

        $ownerId = $this->getUploadOwnerId($filename);
        if ($ownerId === null) {
            return false;
        }

        // A direct uploader download needs no post context. Once a caller
        // supplies a post/domain pair, however, the exact file must be
        // referenced by that post before either uploader or reader access
        // can be granted through the association.
        if ($actor !== null && (int) $ownerId === (int) $actor->id) {
            return true;
        }

        return $hasPostContext
            && $post !== null
            && $this->postAccess->canReadInDomain($actor, $post, $groupId);
    }
    /**
     * Confirm that the exact registered storage path is embedded in the post.
     * Legacy content may store either "uploads/..." or "protected/uploads/...";
     * absolute same-site URLs and URL-encoded paths are normalized as well.
     * The local_file editor field is deliberately excluded: it is a client-side
     * path, not a registered private attachment reference.
     */
    public function isReferencedByPost(DomainPost $post, string $filename): bool
    {
        $expectedPath = $this->normalizeReferencePath($filename);
        if ($expectedPath === null) {
            return false;
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $document = new \\DOMDocument();
            $loaded = @$document->loadHTML(
                '<!doctype html><html><body>' . (string) $post->post_content . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
            if (!$loaded) {
                return false;
            }

            foreach ($document->getElementsByTagName('*') as $element) {
                foreach (['src', 'href'] as $attribute) {
                    if (!$element->hasAttribute($attribute)) {
                        continue;
                    }

                    if ($this->normalizeReferencePath($element->getAttribute($attribute)) === $expectedPath) {
                        return true;
                    }
                }
            }

            return false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    private function normalizeReferencePath(string $reference): ?string
    {
        $reference = html_entity_decode(trim($reference), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($reference === '' || str_contains($reference, chr(0))) {
            return null;
        }

        $parts = parse_url($reference);
        if ($parts === false) {
            return null;
        }

        if (isset($parts['host'])) {
            $applicationHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            if (!is_string($applicationHost) || strcasecmp($parts['host'], $applicationHost) !== 0) {
                return null;
            }
        }

        $path = rawurldecode((string) ($parts['path'] ?? ''));
        if ($path === '' || str_contains($path, '\\\\')) {
            return null;
        }

        $path = ltrim($path, '/');
        if (str_starts_with($path, 'protected/')) {
            $path = substr($path, strlen('protected/'));
        }

        if ($path === '' || in_array('.', explode('/', $path), true) || in_array('..', explode('/', $path), true)) {
            return null;
        }

        return $path;
    }

}
