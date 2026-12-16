<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-10">
        <form method="POST" action="{{ route('install.setLocale') }}" class="mb-8 flex flex-wrap items-center justify-between gap-3">
            @csrf
            <label for="locale" class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.choose_lang') }}</label>
            <select name="locale" id="locale" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                <option value="en" {{ app()->getLocale() === 'en' ? 'selected' : '' }}>English</option>
                <option value="zh" {{ app()->getLocale() === 'zh' ? 'selected' : '' }}>简体中文</option>
                <option value="ja" {{ app()->getLocale() === 'ja' ? 'selected' : '' }}>日本語</option>
                <option value="fr" {{ app()->getLocale() === 'fr' ? 'selected' : '' }}>Français</option>
            </select>
        </form>

        <div class="text-center">
            <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ __('installer.welcome') }}</h2>
            <p class="mx-auto mt-4 max-w-xl leading-7 text-slate-600 dark:text-slate-300">{{ __('installer.description') }}</p>

            @if (session('message'))
                <p class="mt-5 rounded-lg bg-emerald-50 p-3 text-sm font-medium text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
                    {{ session('message') }}
                </p>
            @endif

            <a href="{{ route('install.envForm') }}" class="mt-8 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('installer.start') }}
            </a>
        </div>
    </section>
@endsection
