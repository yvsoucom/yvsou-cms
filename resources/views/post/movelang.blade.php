<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('post.move_targetlang')"
            :description="__('Move this post to the selected language.')"
            :eyebrow="__('Post management')"
        />
        <x-ui.panel>
            <form id="copypostlink" method="POST" action="{{ route('post.movelangupdate', compact('groupid', 'pid')) }}" class="space-y-5">
                @csrf
                @method('PATCH')
                <input type="hidden" name="groupid" value="{{ $groupid }}">
                <input type="hidden" name="pid" value="{{ $pid }}">

                <x-form-field id="language" :label="__('post.select_lang')">
                    <select name="language" id="language" class="ui-form-control">
                        @foreach ($langIdSet as $item)
                            <option value="{{ $item['langid'] }}">{{ $item['language'] }}</option>
                        @endforeach
                    </select>
                </x-form-field>

                <div class="flex justify-end">
                    <x-primary-button>{{ __('post.move_targetlang') }}</x-primary-button>
                </div>
            </form>
        </x-ui.panel>
    </x-ui.page>
@endsection
