<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-6 px-4 py-6 dark:text-gray-200">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Comment moderation</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Review comments awaiting approval for this post.</p>
        </div>
        <a href="{{ route('post.index', ['groupid' => $groupid, 'pid' => $pid]) }}"
           class="rounded border px-3 py-2 text-sm hover:bg-gray-100 dark:border-gray-600 dark:hover:bg-gray-800">
            Back to post
        </a>
    </div>

    @if (session('status'))
        <div role="status" class="rounded border border-green-300 bg-green-50 px-4 py-3 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200">
            {{ session('status') }}
        </div>
    @endif

    @forelse ($comments as $comment)
        <article class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700" data-comment-id="{{ $comment->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-gray-600 dark:text-gray-400">
                <span>{{ $comment->user->name ?? 'Guest' }}</span>
                <time datetime="{{ $comment->comment_date?->toISOString() }}">{{ $comment->comment_date }}</time>
            </div>
            <div class="whitespace-pre-wrap break-words text-gray-900 dark:text-gray-100">{{ $comment->comment_content }}</div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('post.comments.approve', ['groupid' => $groupid, 'pid' => $pid, 'commentid' => $comment->id]) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="rounded bg-green-700 px-4 py-2 text-sm font-medium text-white hover:bg-green-800">
                        Approve
                    </button>
                </form>
                <form method="POST" action="{{ route('post.comments.reject', ['groupid' => $groupid, 'pid' => $pid, 'commentid' => $comment->id]) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="rounded bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800">
                        Reject
                    </button>
                </form>
            </div>
        </article>
    @empty
        <p class="rounded border border-dashed border-gray-300 p-6 text-center text-gray-600 dark:border-gray-700 dark:text-gray-400">
            There are no comments awaiting moderation.
        </p>
    @endforelse
</div>
@endsection
