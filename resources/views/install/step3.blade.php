<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-8">
        <div class="mb-7">
            <p class="text-sm font-medium text-indigo-600 dark:text-indigo-400">{{ __('installer.admin_setup') }}</p>
            <h2 class="mt-1 text-xl font-bold sm:text-2xl">{{ __('installer.title') }}</h2>
        </div>

        <form method="POST" action="{{ route('install.saveAdmin') }}" class="space-y-2">
            @csrf
            <x-install.input name="name" label="installer.admin_name" required />
            <x-install.input name="email" label="installer.admin_email" type="email" required />
            <x-install.input name="password" label="installer.admin_password" type="password" required />
            <div class="flex justify-end border-t border-slate-200 pt-5 dark:border-slate-700">
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                    {{ __('installer.create_admin') }}
                </button>
            </div>
        </form>
    </section>
@endsection
