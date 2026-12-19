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
use App\Services\PostAccessService;
use App\Services\ConstantService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CommentController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            /** @var \Illuminate\Pagination\LengthAwarePaginator $comments */
            $comments = DomainComment::query()
                ->select(['id', 'postid', 'comment_content', 'comment_date', 'comment_parent'])
                ->with('post:id,rights,post_status')
                ->where('comment_approved', 1)
                ->orderByDesc('comment_date')
                ->paginate(20);

            $access = app(PostAccessService::class);
            $items = $comments->getCollection();

            // Authorize each distinct parent post once. The eager-loaded relation
            // removes the per-comment post lookup while retaining the shared ACL.
            $posts = $items->map(fn (DomainComment $comment) => $comment->post)
                ->filter()
                ->unique('id')
                ->values();
            $readablePostIds = $access
                ->filterReadablePosts(auth()->user(), $posts)
                ->modelKeys();

            $visibleItems = $items->filter(
                fn (DomainComment $comment): bool => in_array(
                    (int) $comment->postid,
                    $readablePostIds,
                    true
                )
            )->values()->all();

            $items->splice(0, $items->count(), $visibleItems);

            // The parent post is an authorization dependency, not part of the
            // public comment resource representation.
            $items->each(fn (DomainComment $comment) => $comment->unsetRelation('post'));

            return ApiResponse::success($comments, 'Comments fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch comments', null, 500);
        }
    }

    /**
     * Return pending/rejected comments only for posts the actor can manage.
     * The public comments index intentionally remains approved-only.
     */
    public function moderationIndex(): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            $mayManageAll = ConstantService::$adminHasAllRights && $actor->isAdmin();

            $comments = DomainComment::query()
                ->select(['id', 'postid', 'comment_content', 'comment_date', 'comment_parent', 'comment_approved'])
                ->with('post:id,post_title,post_author,post_status')
                ->whereIn('comment_approved', [
                    DomainComment::STATUS_PENDING,
                    DomainComment::STATUS_REJECTED,
                ])
                ->whereHas('post', function ($posts) use ($actor, $mayManageAll): void {
                    $posts->where('post_status', '!=', 2)
                        ->whereExists(function ($associations): void {
                            $associations->selectRaw('1')
                                ->from('domain_post_ids')
                                ->whereColumn('domain_post_ids.postid', 'domain_posts.id')
                                ->where('domain_post_ids.isTrash', false);
                        });

                    if (!$mayManageAll) {
                        $posts->where('post_author', $actor->id);
                    }
                })
                ->orderByDesc('comment_date')
                ->paginate(20)
                ->through(static fn (DomainComment $comment): array => [
                    'id' => (int) $comment->id,
                    'postid' => (int) $comment->postid,
                    'post_title' => $comment->post?->post_title,
                    'comment_content' => $comment->comment_content,
                    'comment_date' => $comment->comment_date,
                    'comment_parent' => (int) $comment->comment_parent,
                    'comment_approved' => (int) $comment->comment_approved,
                ]);

            return ApiResponse::success($comments, 'Comment moderation queue fetched');
        } catch (HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch comment moderation queue', null, 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $comment = DomainComment::query()
                ->select(['id', 'postid', 'comment_content', 'comment_date', 'comment_parent'])
                ->with('post:id,rights,post_status')
                ->where('comment_approved', 1)
                ->find($id);
            if ($comment === null) {
                return ApiResponse::error('Comment not found', ['id' => $id], 404);
            }

            $post = $comment->post;
            if (!$post || !app(PostAccessService::class)->canRead(auth()->user(), $post)) {
                return ApiResponse::error('Comment not found', null, 404);
            }

            $comment->unsetRelation('post');

            return ApiResponse::success($comment, 'Comment fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch comment', null, 500);
        }
    }

    public function store(StoreCommentRequest $request): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);

            $payload = $request->validated();
            $comment = app(\App\Services\PostCommentService::class)->create(
                $actor,
                (int) $payload['postid'],
                $payload['comment_content'],
                isset($payload['comment_parent']) ? (int) $payload['comment_parent'] : null,
                null,
                request()->ip(),
            );
            $comment->makeHidden(['userid', 'comment_ip', 'comment_approved']);

            return ApiResponse::success($comment, 'Comment created', 201);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ApiResponse::error('Comment not found', null, 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to create comment', null, 500);
        }
    }

    public function update(UpdateCommentRequest $request, int $id): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);
            $updatedComment = app(\App\Services\PostCommentService::class)->update($actor, $id, $request->validated());
            $updatedComment->makeHidden(['userid', 'comment_ip', 'comment_approved']);

            return ApiResponse::success($updatedComment, 'Comment updated');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ApiResponse::error('Comment not found', null, 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to update comment', null, 500);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);
            app(\App\Services\PostCommentService::class)->delete($actor, $id);

            return ApiResponse::success(['id' => $id], 'Comment deleted');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ApiResponse::error('Comment not found', null, 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to delete comment', null, 500);
        }
    }

    public function approve(int $id): JsonResponse
    {
        return $this->moderate($id, DomainComment::STATUS_APPROVED);
    }

    public function reject(int $id): JsonResponse
    {
        return $this->moderate($id, DomainComment::STATUS_REJECTED);
    }

    private function moderate(int $id, int $status): JsonResponse
    {
        try {
            $actor = auth()->user();
            abort_unless($actor !== null, 401);
            $comment = DomainComment::query()->findOrFail($id);
            $updated = app(\App\Services\PostCommentService::class)->moderate(
                $actor,
                null,
                (int) $comment->postid,
                $id,
                $status,
            );
            $updated->makeHidden(['userid', 'comment_ip']);

            return ApiResponse::success($updated, $status === DomainComment::STATUS_APPROVED ? 'Comment approved' : 'Comment rejected');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ApiResponse::error('Comment not found', null, 404);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to moderate comment', null, 500);
        }
    }

}
