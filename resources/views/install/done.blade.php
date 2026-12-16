<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('title', __('installer.install_complete_title'))

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-10">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300" aria-hidden="true">
            ✓
        </div>

        <h2 class="mt-5 text-2xl font-bold tracking-tight sm:text-3xl">
            {{ __('installer.install_complete_title') }}
        </h2>
        <p class="mx-auto mt-4 max-w-xl leading-7 text-slate-600 dark:text-slate-300">
            {{ __('installer.install_complete_message') }}
        </p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}"
                class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('installer.goto_home') }}
            </a>
            <a href="{{ route('login') }}"
                class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900">
                {{ __('installer.goto_admin') }}
            </a>
        </div>

        <p class="mt-8 text-sm leading-6 text-slate-500 dark:text-slate-400">
            {{ __('installer.security_note') }}
        </p>
    </section>
@endsection
