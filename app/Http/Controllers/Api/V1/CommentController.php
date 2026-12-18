<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * @created 2026-05-05
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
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
            $access = app(PostAccessService::class);
            $items = $comments->getCollection();
            $visibleItems = $items->filter(function (DomainComment $comment) use ($access): bool {
                $post = DomainPost::query()->find($comment->postid);
                return $post !== null && $access->canRead(auth()->user(), $post);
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
            if (!$post || !app(PostAccessService::class)->canRead(auth()->user(), $post)) {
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
            if (!$post || !app(PostAccessService::class)->canComment(auth()->user(), $post)) {
                return ApiResponse::error('You do not have permission to comment on this post', null, 403);
            }
            $parentId = (int) ($payload['comment_parent'] ?? 0);
            if ($parentId > 0 && !DomainComment::query()
                ->where('id', $parentId)
                ->where('postid', $post->id)
                ->exists()) {
                return ApiResponse::error('Parent comment must belong to the same post', null, 422);
            }

            $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
            $payload['comment_content'] = $purifier->purify($payload['comment_content']);
            $payload['userid'] = (int) auth()->id();
            $payload['comment_approved'] = 0;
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
            if ($payload === []) {
                return ApiResponse::error('At least one field must be provided', null, 422);
            }

            $parentId = (int) ($payload['comment_parent'] ?? 0);
            if ($parentId === (int) $comment->id) {
                return ApiResponse::error('A comment cannot be its own parent', null, 422);
            }
            if ($parentId > 0 && !DomainComment::query()
                ->where('id', $parentId)
                ->where('postid', $comment->postid)
                ->exists()) {
                return ApiResponse::error('Parent comment must belong to the same post', null, 422);
            }

            if (array_key_exists('comment_content', $payload)) {
                $purifier = new \HTMLPurifier(\HTMLPurifier_Config::createDefault());
                $payload['comment_content'] = $purifier->purify($payload['comment_content']);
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
