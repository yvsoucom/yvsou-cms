<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.mailsettings'))

@section('admin-content')
    <div class="admin-page-heading">
        <div>
            <h1 class="admin-page-title">{{ __('mail.Mail Settings') }}</h1>
            <p class="admin-page-description">{{ __('Configure the outgoing mail transport used by the application.') }}</p>
        </div>
    </div>

    @if (session('success'))
        <div role="status" class="mb-5 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200">
            {{ session('success') }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.setmail.update') }}" class="max-w-3xl space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        @csrf

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            @foreach (['host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name'] as $field)
                <div class="{{ in_array($field, ['host', 'username', 'password', 'from_address', 'from_name'], true) ? 'sm:col-span-2' : '' }}">
                    <label for="mail-{{ $field }}" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
                        {{ __('mail.' . str_replace('_', ' ', $field)) }}
                    </label>
                    <input
                        id="mail-{{ $field }}"
                        type="{{ $field === 'password' ? 'password' : 'text' }}"
                        name="{{ $field }}"
                        value="{{ $field === 'password' ? '' : old($field, $settings[$field] ?? '') }}"
                        @if ($field === 'password') autocomplete="new-password" placeholder="{{ __('Leave blank to keep the current password') }}" @else autocomplete="off" @endif
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                    >
                    @error($field)
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('mail.Save Settings') }}
            </button>
        </div>
    </form>
@endsection
