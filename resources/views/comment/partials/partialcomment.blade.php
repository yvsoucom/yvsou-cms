<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<article class="comment-card">
    <header class="comment-card-header">
        <div class="comment-author">
            <span class="comment-avatar" aria-hidden="true">
                {{ \Illuminate\Support\Str::of($comment->user->name ?? 'Guest')->substr(0, 1)->upper() }}
            </span>
            <div class="comment-author-details">
                <strong>{{ $comment->user->name ?? 'Guest' }}</strong>
                <time class="comment-date">{{ $comment->comment_date }}</time>
            </div>
        </div>
    </header>

    <div class="comment-content">
        {!! nl2br(e($comment->comment_content)) !!}

        <span class="comment-version"><ins>PostVer {{ $comment->post_version }}</ins></span>
    </div>

    @auth
        @if (Auth::user()->canComment($pid, $groupid, 'WRITE'))
            <div class="comment-card-actions">
                <button
                    type="button"
                    onclick="toggleReplyForm('reply-form-{{ $comment->id }}', this)"
                    aria-controls="reply-form-{{ $comment->id }}"
                    aria-expanded="false"
                    class="comment-inline-reply"
                >
                    {{ __('post.Reply') }}
                </button>
            </div>

            <div id="reply-form-{{ $comment->id }}" class="comment-reply-editor" hidden>
                <form method="POST" action="{{ route('post.commentstore') }}" class="comment-reply-form">
                    @csrf
                    <input type="hidden" name="groupid" value="{{ $groupid }}">
                    <input type="hidden" name="comment_postid" value="{{ $pid }}">
                    <input type="hidden" name="comment_parent" value="{{ $comment->id }}">

                    <label class="comment-reply-label" for="comment-content-{{ $comment->id }}">
                        {{ __('post.yourreply') }}
                    </label>
                    <textarea
                        id="comment-content-{{ $comment->id }}"
                        name="comment_content"
                        rows="4"
                        class="ui-form-control comment-reply-textarea"
                        placeholder="{{ __('post.yourreply') }}"
                    ></textarea>

                    <div class="comment-reply-actions">
                        <button type="submit" class="ui-button ui-button-primary">
                            {{ $rsubmit ?? __('post.submitreply') }}
                        </button>
                    </div>
                </form>
            </div>
        @endif
    @else
        <p class="comment-login-prompt">
            {{ $cneedloginreply ?? __('post.plslogin') }}
            <a href="{{ route('login') }}">{{ $rlogin ?? __('post.Login') }}</a>
        </p>
    @endauth

    @if ($comment->children->isNotEmpty())
        <div class="comment-children">
            @foreach ($comment->children as $child)
                @include('comment.partials.partialcomment', ['comment' => $child])
            @endforeach
        </div>
    @endif
</article>
