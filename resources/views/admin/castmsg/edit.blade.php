<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.castmsg'))

@section('admin-content')
    <x-ui.page>
    <x-admin.page-heading
        :title="__('message.newplatformcast')"
        :description="__('Publish a message to the platform.')"
    />

    <x-ui.panel class="max-w-2xl">
    <form action="{{ route('admin.castmsg.update') }}" method="POST" class="space-y-5">
        @csrf

        <div>
            <label for="message" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ __('message.message') }}
            </label>
            <textarea id="message" name="message" rows="6"
                class="ui-form-control"
                placeholder="{{ __('Type your message here...') }}">{{ old('message') }}</textarea>
            @error('message')
                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <x-primary-button>
                {{ __('message.savemessage') }}
            </x-primary-button>
        </div>
    </form>
    </x-ui.panel>
    </x-ui.page>
@endsection
