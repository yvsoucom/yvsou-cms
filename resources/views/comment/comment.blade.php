<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<div class="comment-thread">
    @auth
        @if (Auth::user()->canComment($pid, $groupid, 'WRITE'))
            <div class="comment-thread-actions">
                <button
                    type="button"
                    onclick="toggleReplyForm('new-reply-form-{{ $pid }}', this)"
                    aria-controls="new-reply-form-{{ $pid }}"
                    aria-expanded="false"
                    class="ui-button ui-button-secondary comment-reply-trigger"
                >
                    <span aria-hidden="true">↩</span>
                    {{ $rfreply ?? __('post.Reply') }}
                </button>
            </div>

            <div id="new-reply-form-{{ $pid }}" class="comment-reply-editor" hidden>
                <form method="POST" action="{{ route('post.commentstore') }}" class="comment-reply-form">
                    @csrf
                    <input type="hidden" name="groupid" value="{{ $groupid }}">
                    <input type="hidden" name="comment_postid" value="{{ $pid }}">
                    <label class="comment-reply-label" for="new-comment-content-{{ $pid }}">
                        {{ __('post.yourreply') }}
                    </label>
                    <textarea
                        id="new-comment-content-{{ $pid }}"
                        name="comment_content"
                        rows="5"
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

    @if (count($comments) > 0)
        <div class="comment-list" aria-label="{{ __('Comments') }}">
            @foreach ($comments as $comment)
                @include('comment.partials.partialcomment', ['comment' => $comment])
            @endforeach
        </div>
    @endif
</div>

<script>
    function toggleReplyForm(formId, trigger) {
        const form = document.getElementById(formId);

        if (!form) {
            return;
        }

        form.hidden = !form.hidden;
        trigger?.setAttribute('aria-expanded', String(!form.hidden));

        if (!form.hidden) {
            form.querySelector('textarea')?.focus();
            form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }
</script>
