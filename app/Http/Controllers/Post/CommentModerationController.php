<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Post;

use App\Http\Controllers\Controller;
use App\Models\DomainComment;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\DomainService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class CommentModerationController extends Controller
{
    public function index(string $groupid, int $pid)
    {
        $this->authorizeModeration($groupid, $pid);

        $comments = DomainComment::query()
            ->with('user')
            ->where('postid', $pid)
            ->where('comment_approved', DomainComment::STATUS_PENDING)
            ->orderBy('comment_date')
            ->orderBy('id')
            ->get();

        return view('comment.moderation', compact('groupid', 'pid', 'comments'));
    }

    public function approve(string $groupid, int $pid, int $commentid)
    {
        return $this->moderate($groupid, $pid, $commentid, DomainComment::STATUS_APPROVED);
    }

    public function reject(string $groupid, int $pid, int $commentid)
    {
        return $this->moderate($groupid, $pid, $commentid, DomainComment::STATUS_REJECTED);
    }

    private function moderate(string $groupid, int $pid, int $commentid, int $status)
    {
        $this->authorizeModeration($groupid, $pid);

        DB::transaction(function () use ($pid, $commentid, $status): void {
            $comment = DomainComment::query()
                ->where('id', $commentid)
                ->where('postid', $pid)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $comment->comment_approved === DomainComment::STATUS_PENDING,
                409,
                'Only pending comments can be moderated.'
            );

            $comment->comment_approved = $status;
            $comment->save();
        }, 3);

        return redirect()
            ->route('post.comments.moderation', compact('groupid', 'pid'))
            ->with('status', $status === DomainComment::STATUS_APPROVED
                ? 'Comment approved.'
                : 'Comment rejected.');
    }

    private function authorizeModeration(string $groupid, int $pid): DomainPost
    {
        $post = DomainPost::query()->findOrFail($pid);

        abort_unless(
            DomainPostId::query()
                ->where('postid', $pid)
                ->where('groupid', $groupid)
                ->where('isTrash', false)
                ->exists()
                && app(DomainService::class)->isActiveDomainPath($groupid),
            404
        );
        abort_unless(Auth::user() !== null && Auth::user()->canManagePaper($pid), 403);

        return $post;
    }
}
