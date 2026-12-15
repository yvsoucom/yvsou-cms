<?php
/**
 * SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * @created 2026-05-05
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */


declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Support\Api\ApiResponse;
use App\Http\Requests\Api\V1\StoreCommentRequest;
use App\Http\Requests\Api\V1\UpdateCommentRequest;
use App\Http\Controllers\Controller;
use App\Models\DomainComment;
use App\Models\DomainPost;
use App\Services\ApiPostAccessService;
use Illuminate\Http\JsonResponse;
use Throwable;

class CommentController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            /** @var \Illuminate\Pagination\LengthAwarePaginator $comments */
            $comments = DomainComment::query()
                ->select(['id', 'postid', 'comment_content', 'comment_date', 'comment_parent'])
                ->where('comment_approved', 1)
                ->orderByDesc('comment_date')
                ->paginate(20);
            $access = app(ApiPostAccessService::class);
            $items = $comments->getCollection();
            $visibleItems = $items->filter(function (DomainComment $comment) use ($access): bool {
                $post = DomainPost::query()->find($comment->postid);
                return $post !== null && $access->canRead($post);
            })->values()->all();
            $items->splice(0, $items->count(), $visibleItems);
            return ApiResponse::success($comments, 'Comments fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch comments', null, 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $comment = DomainComment::query()
                ->select(['id', 'postid', 'comment_content', 'comment_date', 'comment_parent'])
                ->where('comment_approved', 1)
                ->find($id);
            if ($comment === null) {
                return ApiResponse::error('Comment not found', ['id' => $id], 404);
            }

            $post = DomainPost::query()->find($comment->postid);
            if (!$post || !app(ApiPostAccessService::class)->canRead($post)) {
                return ApiResponse::error('Comment not found', null, 404);
            }

            return ApiResponse::success($comment, 'Comment fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch comment', null, 500);
        }
    }

    public function store(StoreCommentRequest $request): JsonResponse
    {
        try {
            $payload = $request->validated();
            $post = DomainPost::query()->find($payload['postid']);
            if (!$post || !app(ApiPostAccessService::class)->canComment($post)) {
                return ApiResponse::error('You do not have permission to comment on this post', null, 403);
            }
            $parentId = (int) ($payload['comment_parent'] ?? 0);
            if ($parentId > 0 && !DomainComment::query()
                ->where('id', $parentId)
                ->where('postid', $post->id)
                ->exists()) {
                return ApiResponse::error('Parent comment must belong to the same post', null, 422);
            }
            $payload['userid'] = (int) auth()->id();
            unset($payload['comment_approved']);
            $payload['comment_date'] = now();
            $payload['comment_ip'] = request()->ip() ?? '0.0.0.0';

            $comment = DomainComment::query()->create($payload);
            $comment->makeHidden(['userid', 'comment_ip', 'comment_approved']);

            return ApiResponse::success($comment, 'Comment created', 201);
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to create comment', null, 500);
        }
    }

    public function update(UpdateCommentRequest $request, int $id): JsonResponse
    {
        try {
            $comment = DomainComment::query()->find($id);
            if ($comment === null) {
                return ApiResponse::error('Comment not found', ['id' => $id], 404);
            }

            if (!$this->canManage($comment)) {
                return ApiResponse::error('Forbidden', null, 403);
            }

            $payload = $request->validated();
            $parentId = (int) ($payload['comment_parent'] ?? 0);
            if ($parentId > 0 && !DomainComment::query()
                ->where('id', $parentId)
                ->where('postid', $comment->postid)
                ->exists()) {
                return ApiResponse::error('Parent comment must belong to the same post', null, 422);
            }

            $comment->fill($payload);
            $comment->save();
            $updatedComment = $comment->fresh();
            $updatedComment->makeHidden(['userid', 'comment_ip', 'comment_approved']);

            return ApiResponse::success($updatedComment, 'Comment updated');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to update comment', null, 500);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $comment = DomainComment::query()->find($id);
            if ($comment === null) {
                return ApiResponse::error('Comment not found', ['id' => $id], 404);
            }

            if (!$this->canManage($comment)) {
                return ApiResponse::error('Forbidden', null, 403);
            }

            $comment->delete();
            return ApiResponse::success(['id' => $id], 'Comment deleted');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to delete comment', null, 500);
        }
    }
    private function canManage(DomainComment $comment): bool
    {
        $user = auth()->user();

        return $user !== null && (
            $user->isAdmin() || (int) $comment->userid === (int) $user->id
        );
    }
}
