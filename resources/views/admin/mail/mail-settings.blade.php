<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.mailsettings'))

@section('admin-content')
    <x-ui.page>
    <x-admin.page-heading
        :title="__('mail.Mail Settings')"
        :description="__('Configure the outgoing mail transport used by the application.')"
    />

    @if (session('success'))
        <x-alert type="success" class="mb-5">
            {{ session('success') }}
        </x-alert>
    @endif

    <x-ui.panel class="max-w-3xl">
    <form method="POST" action="{{ route('admin.setmail.update') }}" class="space-y-5">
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
                        class="ui-form-control"
                    >
                    @error($field)
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach
        </div>

        <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-slate-800">
            <x-primary-button>
                {{ __('mail.Save Settings') }}
            </x-primary-button>
        </div>
    </form>
    </x-ui.panel>
    </x-ui.page>
@endsection
