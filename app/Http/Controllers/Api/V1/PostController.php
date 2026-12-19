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
use App\Services\PostApiResourceService;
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
            $visibleItems = app(PostAccessService::class)->filterReadablePosts(auth()->user(), $items);
            $items->splice(0, $items->count(), $visibleItems->all());
            app(PostApiResourceService::class)->attachDomainIds($visibleItems);
            return ApiResponse::success($posts, 'Posts fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch posts', null, 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $post = DomainPost::query()->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status', 'post_author', 'revised_author'])->find($id);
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
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            $payload = $request->validated();
            $groupId = $payload['groupid'];
            unset($payload['groupid']);
            $title = $payload['post_title'];
            $content = $payload['post_content'];
            unset($payload['post_title'], $payload['post_content']);
            $attributes = array_merge([
                'rights' => '44444',
                'comment_rights' => '66666',
                'canzip' => false,
            ], $payload);

            $post = app(\App\Services\PostCreationService::class)->create(
                $actor,
                $groupId,
                $title,
                $content,
                $attributes,
                $request->ip(),
            );

            $post->setAttribute('domain_id', $groupId);
            $post->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($post, 'Post created', 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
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
            $expectedUpdatedAt = $payload['expected_updated_at'] ?? null;
            unset($payload['expected_updated_at']);

            $actor = auth()->user();
            abort_unless($actor instanceof \App\Models\User, 401);

            $updateResult = app(\App\Services\PostUpdateService::class)->update(
                $actor,
                $id,
                $payload,
                $expectedUpdatedAt,
                $request->ip(),
            );
            $updatedPost = $updateResult['post'];
            $updatedPost->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($updatedPost, 'Post updated');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to update post', null, 500);
        }
    }

    public function destroy(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'groupid' => ['required', 'string', 'exists:domain_managers,domainid'],
            ]);
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            app(\App\Services\PostLifecycleService::class)->trash(
                $actor,
                $id,
                (string) $validated['groupid'],
            );

            return ApiResponse::success([
                'id' => $id,
                'groupid' => (string) $validated['groupid'],
                'isTrash' => true,
            ], 'Post association moved to trash');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to move post association to trash', null, 500);
        }
    }

    public function restore(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'groupid' => ['required', 'string', 'exists:domain_managers,domainid'],
            ]);
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            app(\App\Services\PostLifecycleService::class)->restore(
                $actor,
                $id,
                (string) $validated['groupid'],
            );

            return ApiResponse::success([
                'id' => $id,
                'groupid' => (string) $validated['groupid'],
                'isTrash' => false,
            ], 'Post association restored');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to restore post association', null, 500);
        }
    }

    public function permanentlyDestroyAssociation(\Illuminate\Http\Request $request, int $id, string $groupid): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            $postDeleted = app(\App\Services\PostLifecycleService::class)->removeTrashedAssociation(
                $actor,
                $id,
                $groupid,
            );

            return ApiResponse::success([
                'id' => $id,
                'groupid' => $groupid,
                'post_deleted' => $postDeleted,
            ], $postDeleted ? 'Post permanently deleted' : 'Post association permanently deleted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to permanently delete post association', null, 500);
        }
    }

    private function canManage(DomainPost $post): bool
    {
        return app(PostAccessService::class)->canManagePost(auth()->user(), $post);
    }
}
