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
use App\Services\ApiPostAccessService;
use Illuminate\Http\JsonResponse;
use Throwable;

class PostController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            /** @var \\Illuminate\\Pagination\\Paginator $posts */
            $posts = DomainPost::query()->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status'])->where('post_status', 0)->orderByDesc('post_date')->simplePaginate(20);
            $items = $posts->getCollection();
            $visibleItems = $items->filter(
                fn (DomainPost $post): bool => app(ApiPostAccessService::class)->canRead($post)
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
            $post = DomainPost::query()->select(['id', 'post_title', 'post_content', 'post_date', 'updated_at', 'post_status', 'post_author', 'revised_author'])->find($id);
            if ($post === null) {
                return ApiResponse::error('Post not found', ['id' => $id], 404);
            }

            if (!app(ApiPostAccessService::class)->canRead($post)) {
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
            $payload['post_author'] = (int) auth()->id();
            $payload['revised_author'] = (int) auth()->id();
            $payload['post_date'] = now();
            $payload['ip'] = substr((string) request()->ip(), 0, 15);
            $payload['md5code'] = md5($payload['post_content']);
            $payload['updated_at'] = now();

            $post = DomainPost::query()->create($payload);
            $post->makeHidden(['post_author', 'revised_author', 'ip', 'md5code', 'rights', 'comment_rights']);

            return ApiResponse::success($post, 'Post created', 201);
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to create post', null, 500);
        }
    }

    public function update(UpdatePostRequest $request, int $id): JsonResponse
    {
        try {
            $post = DomainPost::query()->find($id);
            if ($post === null) {
                return ApiResponse::error('Post not found', ['id' => $id], 404);
            }

            if (!$this->canManage($post)) {
                return ApiResponse::error('Forbidden', null, 403);
            }

            $payload = $request->validated();
            unset($payload['post_author'], $payload['revised_author']);
            $payload['revised_author'] = (int) auth()->id();
            $payload['updated_at'] = now();
            $post->fill($payload);
            $post->save();

            $updatedPost = $post->fresh();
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
            $post = DomainPost::query()->find($id);
            if ($post === null) {
                return ApiResponse::error('Post not found', ['id' => $id], 404);
            }

            if (!$this->canManage($post)) {
                return ApiResponse::error('Forbidden', null, 403);
            }

            $post->post_status = 2;
            $post->updated_at = now();
            $post->save();
            return ApiResponse::success(['id' => $id], 'Post moved to trash');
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
