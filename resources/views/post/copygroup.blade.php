<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('post.copy_targetid')"
            :description="__('Copy this post to another domain.')"
            :eyebrow="__('Post management')"
        />
        <x-ui.panel>
            <form id="copypostlink" method="POST" action="{{ route('post.copygroupupdate', compact('groupid', 'pid')) }}" class="space-y-5">
                @csrf
                @method('PATCH')
                <input type="hidden" name="groupid" value="{{ $groupid }}">
                <input type="hidden" name="pid" value="{{ $pid }}">

                <x-form-field id="editor" :label="__('post.target_groupid')">
                    <input type="text" name="desgroupid" id="editor" maxlength="350"
                        class="ui-form-control" value="">
                </x-form-field>

                <div class="flex justify-end">
                    <x-primary-button>{{ __('post.copy_targetid') }}</x-primary-button>
                </div>
            </form>
        </x-ui.panel>
    </x-ui.page>
@endsection
