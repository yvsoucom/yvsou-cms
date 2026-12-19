<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('Comment moderation')"
            :description="__('Review comments awaiting approval for this post.')"
            :eyebrow="__('Post management')"
        >
            <x-slot:actions>
                <x-secondary-button type="button" onclick="window.location.href='{{ route('post.index', ['groupid' => $groupid, 'pid' => $pid]) }}'">
                    {{ __('Back to post') }}
                </x-secondary-button>
            </x-slot:actions>
        </x-admin.page-heading>

        @if (session('status'))
            <x-alert type="success">{{ session('status') }}</x-alert>
        @endif

        <x-ui.panel :title="__('Comments awaiting review')">
            <div class="space-y-4">
                @forelse ($comments as $comment)
                    <article class="rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface-muted)] p-4"
                        data-comment-id="{{ $comment->id }}">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm text-[var(--ui-text-muted)]">
                            <span>{{ $comment->user->name ?? 'Guest' }}</span>
                            <time datetime="{{ $comment->comment_date?->toISOString() }}">{{ $comment->comment_date }}</time>
                        </div>
                        <div class="whitespace-pre-wrap break-words text-[var(--ui-text)]">{{ $comment->comment_content }}</div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('post.comments.approve', ['groupid' => $groupid, 'pid' => $pid, 'commentid' => $comment->id]) }}">
                                @csrf
                                @method('PATCH')
                                <x-primary-button>{{ __('Approve') }}</x-primary-button>
                            </form>
                            <form method="POST" action="{{ route('post.comments.reject', ['groupid' => $groupid, 'pid' => $pid, 'commentid' => $comment->id]) }}">
                                @csrf
                                @method('PATCH')
                                <x-danger-button>{{ __('Reject') }}</x-danger-button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="rounded-xl border border-dashed border-[var(--ui-border)] px-5 py-8 text-center text-sm text-[var(--ui-text-muted)]">
                        {{ __('There are no comments awaiting moderation.') }}
                    </p>
                @endforelse
            </div>
        </x-ui.panel>
    </x-ui.page>
@endsection
