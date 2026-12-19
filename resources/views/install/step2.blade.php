{{-- SPDX-FileCopyrightText: (c) 2025-2026 Hangzhou Domain Zones Technology Co., Ltd. --}}
{{-- SPDX-FileContributor: Lican Huang --}}
{{-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary --}}
@extends('layouts.install')

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-10">
        <p class="text-sm font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">{{ __('installer.Step 2: Guide') }}</p>
        <h2 class="mt-2 text-2xl font-bold">{{ __('installer.Step 2: Setup Guide') }}</h2>
        <p class="mt-5 leading-7 text-slate-600 dark:text-slate-300">{{ __('installer.Please make sure your database and environment are ready. Please backup your database first.
            After reading, click “Next” to run the migrations and setup your admin account.') }}</p>

        <a href="{{ route('install.migrate') }}" class="mt-8 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
            {{ __('installer.Next') }}
        </a>
    </section>
@endsection
