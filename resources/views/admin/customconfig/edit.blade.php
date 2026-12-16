<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.custompagesettings'))

@section('admin-content')
    <div class="admin-page-heading">
        <div>
            <h1 class="admin-page-title">{{ __('setpages.editpages') }}</h1>
            <p class="admin-page-description">{{ __('Edit the public information pages displayed by your site.') }}</p>
        </div>
    </div>

    @if (session('success'))
        <div role="status" class="mb-5 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200">
            {{ session('success') }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.setcustomconfig.update') }}" class="max-w-4xl space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        @csrf

        @foreach (['about', 'contact', 'terms', 'privacy'] as $field)
            <div>
                <label for="page-{{ $field }}" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    {{ __('setpages.' . $field) }}
                </label>
                <textarea id="page-{{ $field }}" name="{{ $field }}" rows="5"
                    class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">{{ old($field, $pages[$field] ?? '') }}</textarea>
                @error($field)
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('setpages.save') }}
            </button>
        </div>
    </form>
@endsection
