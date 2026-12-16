<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.castmsg'))

@section('admin-content')
    <div class="admin-page-heading">
        <div>
            <h1 class="admin-page-title">{{ __('message.newplatformcast') }}</h1>
            <p class="admin-page-description">{{ __('Publish a message to the platform.') }}</p>
        </div>
    </div>

    <form action="{{ route('admin.castmsg.update') }}" method="POST" class="max-w-2xl space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        @csrf

        <div>
            <label for="message" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ __('message.message') }}
            </label>
            <textarea id="message" name="message" rows="6"
                class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                placeholder="{{ __('Type your message here...') }}">{{ old('message') }}</textarea>
            @error('message')
                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('message.savemessage') }}
            </button>
        </div>
    </form>
@endsection
