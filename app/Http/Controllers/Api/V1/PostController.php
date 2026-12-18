<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Support\Api\ApiResponse;

use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Requests\Api\V1\UpdatePostRequest;
use App\Http\Controllers\Controller;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\PostAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Throwable;

class PostController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            /** @var \Illuminate\Pagination\Paginator $posts */
            $posts = DomainPost::query()->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status'])->where('post_status', 0)->orderByDesc('post_date')->simplePaginate(20);
            $items = $posts->getCollection();
            $visibleItems = $items->filter(
                fn (DomainPost $post): bool => app(PostAccessService::class)->canRead(auth()->user(), $post)
            )->values()->all();
            $items->splice(0, $items->count(), $visibleItems);
            return ApiResponse::success($posts, 'Posts fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch posts', null, 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $post = DomainPost::query()->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status', 'post_author', 'revised_author', 'rights', 'comment_rights'])->find($id);
            if ($post === null) {
                return ApiResponse::error('Post not found', ['id' => $id], 404);
            }

            if (!app(PostAccessService::class)->canRead(auth()->user(), $post)) {
                return ApiResponse::error('Post not found', null, 404);
            }
            $post->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($post, 'Post fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch post', null, 500);
        }
    }

    public function store(StorePostRequest $request): JsonResponse
    {
        try {
            $payload = $request->validated();
            $groupId = $payload['groupid'];
            unset($payload['groupid']);

            $access = app(PostAccessService::class);
            if (!$access->canWriteToDomain(auth()->user(), $groupId)) {
                return ApiResponse::error('You do not have permission to create posts in this domain', null, 403);
            }

            $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
            $title = $purifier->purify($payload['post_title']);
            $content = $purifier->purify($payload['post_content']);
            $now = now();
            $userId = (int) auth()->id();

            $post = DB::transaction(function () use ($payload, $groupId, $title, $content, $now, $userId, $request): DomainPost {
                app(\App\Services\DomainService::class)->lockActiveDomainPathForMutation($groupId);
                abort_unless($access->canWriteToDomain(auth()->user(), $groupId), 403,
                    'You do not have permission to create posts in this domain.');

                $post = DomainPost::query()->create([
                    'post_title' => $title,
                    'post_content' => $content,
                    'post_author' => $userId,
                    'revised_author' => $userId,
                    'post_date' => $now,
                    'updated_at' => $now,
                    'post_status' => 0,
                    'ip' => (string) ($request->ip() ?? '0.0.0.0'),
                    'md5code' => md5($content),
                    'rights' => $payload['rights'] ?? '44444',
                    'comment_rights' => $payload['comment_rights'] ?? '66666',
                    'canzip' => $payload['canzip'] ?? false,
                ]);

                DomainPostId::query()->create([
                    'postid' => $post->id,
                    'groupid' => $groupId,
                    'lang' => (int) app(\App\Services\LocaleService::class)->getcurlang(),
                    'guserid' => $userId,
                    'gDate' => $now,
                    'isTrash' => false,
                ]);

                return $post;
            });

            $post->setAttribute('domain_id', $groupId);
            $post->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($post, 'Post created', 201);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to create post', null, 500);
        }
    }

    public function update(UpdatePostRequest $request, int $id): JsonResponse
    {
        try {
            $payload = $request->validated();
            if ($payload === []) {
                return ApiResponse::error('At least one field must be provided', null, 422);
            }

            if (array_key_exists('post_content', $payload)) {
                $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
                $payload['post_content'] = $purifier->purify($payload['post_content']);
                $payload['md5code'] = md5($payload['post_content']);
            }

            // Optional optimistic concurrency protects clients that submit the
            // timestamp they read; the row lock serializes API writers with the
            // web editor's post-row lock.
            $expectedUpdatedAt = $payload['expected_updated_at'] ?? null;
            unset($payload['expected_updated_at']);
            $payload['revised_author'] = (int) auth()->id();
            $payload['updated_at'] = now();

            $result = DB::transaction(function () use ($id, $payload, $expectedUpdatedAt): array {
                $post = app(\App\Services\PostMutationService::class)->lockPostOrNull($id);
                if ($post === null) {
                    return ['outcome' => 'not_found'];
                }

                if (!$this->canManage($post)) {
                    return ['outcome' => 'forbidden'];
                }

                if ($expectedUpdatedAt !== null) {
                    $expected = \Illuminate\Support\Carbon::parse($expectedUpdatedAt);
                    if ($post->updated_at === null || !$expected->equalTo($post->updated_at)) {
                        return [
                            'outcome' => 'conflict',
                            'current_updated_at' => $post->updated_at?->toISOString(),
                        ];
                    }
                }

                $post->fill($payload);
                $post->save();

                return ['outcome' => 'updated', 'post' => $post->fresh()];
            }, 3);

            if ($result['outcome'] === 'not_found') {
                return ApiResponse::error('Post not found', ['id' => $id], 404);
            }
            if ($result['outcome'] === 'forbidden') {
                return ApiResponse::error('Forbidden', null, 403);
            }
            if ($result['outcome'] === 'conflict') {
                return ApiResponse::error(
                    'Post has changed since it was loaded',
                    ['current_updated_at' => $result['current_updated_at']],
                    409
                );
            }

            $updatedPost = $result['post'];
            $updatedPost->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($updatedPost, 'Post updated');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to update post', null, 500);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($id): string {
                $post = app(\App\Services\PostMutationService::class)->lockPostOrNull($id);
                if ($post === null) {
                    return 'not_found';
                }

                if (!$this->canManage($post)) {
                    return 'forbidden';
                }

                $post->post_status = 2;
                $post->updated_at = now();
                $post->save();

                return 'trashed';
            }, 3);

            return match ($result) {
                'not_found' => ApiResponse::error('Post not found', ['id' => $id], 404),
                'forbidden' => ApiResponse::error('Forbidden', null, 403),
                default => ApiResponse::success(['id' => $id], 'Post moved to trash'),
            };
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to delete post', null, 500);
        }
    }

    private function canManage(DomainPost $post): bool
    {
        $user = auth()->user();

        return $user !== null && (
            $user->isAdmin()
            || (int) $post->post_author === (int) $user->id
            || (int) $post->revised_author === (int) $user->id
        );
    }
}
