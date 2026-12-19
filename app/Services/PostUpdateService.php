<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainPost;
use App\Models\PostReversion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shared, revision-preserving post update workflow for Web and API clients.
 */
final class PostUpdateService
{
    public function __construct(
        private readonly PostAccessService $access,
        private readonly PostMutationService $mutations,
        private readonly ReversionService $reversions,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes Only validated post attributes.
     */
    public function update(
        User $actor,
        int $postId,
        array $attributes,
        ?string $expectedUpdatedAt = null,
        ?string $ip = null,
        ?string $requiredGroupId = null,
    ): array {
        abort_unless($attributes !== [], 422, 'At least one field must be provided.');

        return DB::transaction(function () use (
            $actor,
            $postId,
            $attributes,
            $expectedUpdatedAt,
            $ip,
            $requiredGroupId,
        ): array {
            $post = $this->mutations->lockPostOrNull($postId);
            abort_if($post === null, 404, 'Post not found.');
            abort_unless($this->access->canManagePost($actor, $post), 403, 'Forbidden.');

            if ($requiredGroupId !== null) {
                $association = $this->mutations->lockAssociation($postId, $requiredGroupId);
                abort_if($association->isTrash, 409, 'A trashed post association cannot be edited.');

                // A valid association under an inactive/trashed domain path is
                // intentionally hidden from Web edit routes as not found.
                abort_unless(
                    $this->access->hasActiveDomainAssociation($post, $requiredGroupId),
                    404,
                    'Post not found.'
                );
            } else {
                // API callers do not select one association; they may update
                // only while at least one active domain path remains.
                abort_unless(
                    $this->access->hasActiveDomainAssociation($post),
                    409,
                    'A post without an active domain association cannot be edited.'
                );
            }
            abort_if((int) $post->post_status === 2, 409, 'A post in the legacy non-public workflow state cannot be edited.');

            if ($expectedUpdatedAt !== null) {
                $expected = Carbon::parse($expectedUpdatedAt);
                abort_unless(
                    $post->updated_at !== null && $expected->equalTo($post->updated_at),
                    409,
                    'Post has changed since it was loaded.'
                );
            }

            $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
            foreach (['post_title', 'post_content'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $attributes[$field] = $purifier->purify((string) $attributes[$field]);
                }
            }

            $oldTitle = (string) $post->post_title;
            $oldContent = (string) $post->post_content;
            $newTitle = array_key_exists('post_title', $attributes)
                ? (string) $attributes['post_title']
                : $oldTitle;
            $newContent = array_key_exists('post_content', $attributes)
                ? (string) $attributes['post_content']
                : $oldContent;
            $contentChanged = $newContent !== $oldContent;
            $titleChanged = $newTitle !== $oldTitle;
            $localFileChanged = array_key_exists('local_file', $attributes)
                && $attributes['local_file'] !== $post->local_file;

            $allowed = [
                'post_title',
                'post_content',
                'rights',
                'comment_rights',
                'canzip',
                'local_file',
            ];
            $attributes = array_intersect_key($attributes, array_flip($allowed));
            if ($attributes === []) {
                abort(422, 'No editable fields were provided.');
            }

            $post->fill($attributes);
            if (!$post->isDirty()) {
                return ['post' => $post->fresh(), 'changed' => false];
            }

            $now = now();
            if ($titleChanged || $contentChanged || $localFileChanged) {
                $revisionQuery = PostReversion::query()->where('postid', $postId);
                $hasExistingRevisions = (clone $revisionQuery)->exists();
                $lastVersion = (int) ((clone $revisionQuery)->max('version') ?? 0);

                // max(version) === 0 is ambiguous: it can mean either no
                // history or a valid existing baseline revision.
                if (!$hasExistingRevisions) {
                    PostReversion::query()->create([
                        'postid' => $postId,
                        'post_title' => $oldTitle,
                        'userid' => (int) $post->post_author,
                        'version' => 0,
                        'base_content' => $oldContent,
                        'md5code' => $post->md5code,
                        'diff' => null,
                        'ip' => $post->ip,
                    ]);
                }

                $diff = $contentChanged
                    ? $this->reversions->generateCompareJson($oldContent, $newContent)
                    : null;

                PostReversion::query()->create([
                    'postid' => $postId,
                    'userid' => (int) $actor->id,
                    'post_title' => $newTitle,
                    'version' => $lastVersion + 1,
                    'base_content' => $contentChanged ? null : $oldContent,
                    'diff' => $diff,
                    'ip' => $ip ?? $post->ip,
                    'updated_at' => $now,
                    'md5code' => md5($newContent),
                ]);
            }

            if ($titleChanged || $contentChanged || $localFileChanged) {
                $attributes['md5code'] = md5($newContent);
            }
            $attributes['revised_author'] = (int) $actor->id;
            $attributes['updated_at'] = $now;
            if ($ip !== null) {
                $attributes['ip'] = $ip;
            }

            $post->fill($attributes);
            $post->save();

            return ['post' => $post->fresh(), 'changed' => true];
        }, 3);
    }
}
