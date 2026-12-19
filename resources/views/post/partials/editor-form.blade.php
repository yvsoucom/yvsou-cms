<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<x-ui.page>
    <x-admin.page-heading :title="$formTitle" :eyebrow="__('post.postcontent')" />

    <x-ui.panel>
        <form method="POST" action="{{ $action }}" @if (! $isLocal) enctype="multipart/form-data" @endif class="space-y-5">
            @csrf
            <input type="hidden" name="groupid" value="{{ $groupid }}">
            @if ($isEdit)
                <input type="hidden" name="postid" value="{{ $post->id }}">
                <input type="hidden" name="expected_updated_at" value="{{ $post->updated_at?->format('Y-m-d H:i:s.u') }}">
            @endif

            <x-form-field id="title" :label="__('post.posttitle')" required>
                <x-text-input id="title" name="title" type="text"
                    :value="old('title', $isEdit ? $post->post_title : '')"
                    placeholder="Enter post title" required />
            </x-form-field>

            <x-form-field id="ys_editor" :label="__('post.postcontent')" error-key="content" required>
                <textarea id="ys_editor" name="content" class="ui-form-control min-h-48"
                    placeholder="Write your content here..." required>{{ old('content', $isEdit ? $post_content : '') }}</textarea>
            </x-form-field>

            @if ($isLocal)
                <x-form-field id="local_file" :label="__('post.localfile')">
                    <x-text-input id="local_file" name="local_file" type="text"
                        :value="old('local_file', $isEdit ? $post->local_file : '')"
                        placeholder="{{ __('post.localfile') }}" />
                </x-form-field>
            @else
                <div id="fileLibraryModal"
                    class="hidden fixed inset-x-[5%] top-[8%] z-[10000] max-h-[84vh] overflow-auto rounded-xl border border-slate-200 bg-white p-4 shadow-2xl dark:border-slate-700 dark:bg-slate-900 sm:inset-x-[10%]"
                    style="z-index: 2147483647;">
                    <button type="button" onclick="closeLibraryModal()" class="ui-button ui-button-secondary float-right">
                        {{ __('post.close') }}
                    </button>
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ __('post.selectfilefromlib') }}</h2>
                    <div id="fileLibraryList" class="mt-4"></div>
                </div>
            @endif

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                <a href="{{ $cancelUrl }}" class="ui-button ui-button-secondary">{{ __('post.Cancel') }}</a>
                <x-primary-button>{{ $submitLabel }}</x-primary-button>
            </div>
        </form>
    </x-ui.panel>
</x-ui.page>
