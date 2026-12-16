<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.custompagesettings'))

@section('admin-content')
    <x-ui.page>
    <x-admin.page-heading
        :title="__('setpages.editpages')"
        :description="__('Edit the public information pages displayed by your site.')"
    />

    @if (session('success'))
        <x-alert type="success" class="mb-5">
            {{ session('success') }}
        </x-alert>
    @endif

    <x-ui.panel class="max-w-4xl">
    <form method="POST" action="{{ route('admin.setcustomconfig.update') }}" class="space-y-5">
        @csrf

        @foreach (['about', 'contact', 'terms', 'privacy'] as $field)
            <div>
                <label for="page-{{ $field }}" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    {{ __('setpages.' . $field) }}
                </label>
                <textarea id="page-{{ $field }}" name="{{ $field }}" rows="5"
                    class="ui-form-control">{{ old($field, $pages[$field] ?? '') }}</textarea>
                @error($field)
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <x-primary-button>
                {{ __('setpages.save') }}
            </x-primary-button>
        </div>
    </form>
    </x-ui.panel>
    </x-ui.page>
@endsection
