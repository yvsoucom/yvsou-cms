<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('title', __('installer.install_complete_title'))

@section('content')
    @php($deploymentMode = in_array($deploymentMode ?? 'both', ['web', 'headless', 'both'], true) ? ($deploymentMode ?? 'both') : 'both')
    <section class="mx-auto max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-9">
        <div class="text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300" aria-hidden="true">
                ✓
            </div>

            <h2 class="mt-5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white sm:text-3xl">
                {{ __('installer.install_complete_title') }}
            </h2>
            <p class="mx-auto mt-3 max-w-xl leading-7 text-slate-600 dark:text-slate-300">
                {{ __('installer.install_complete_message') }}
            </p>
        </div>

        <div class="mt-7 rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 dark:border-indigo-900 dark:bg-indigo-950/30">
            <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">
                {{ __('installer.completion_mode_label') }}
            </p>
            <p class="mt-1 text-base font-semibold text-slate-900 dark:text-white">
                {{ __('installer.deployment_' . $deploymentMode) }}
            </p>
            <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                @if ($deploymentMode === 'headless')
                    {{ __('installer.completion_headless_note') }}
                @elseif ($deploymentMode === 'web')
                    {{ __('installer.completion_web_note') }}
                @else
                    {{ __('installer.completion_both_note') }}
                @endif
            </p>
        </div>

        <div class="mt-7">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">
                {{ __('installer.completion_next_steps_title') }}
            </h3>
            <div class="mt-3 flex flex-wrap gap-3">
                @if ($deploymentMode !== 'headless')
                    <a href="{{ route('home') }}"
                        class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                        {{ __('installer.goto_home') }}
                    </a>
                    <a href="{{ route('login') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900">
                        {{ __('installer.goto_admin') }}
                    </a>
                @endif

                @if ($deploymentMode !== 'web')
                    <a href="{{ url('/api/v1/openapi.yaml') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900">
                        {{ __('installer.completion_api_docs') }}
                    </a>
                @endif

                <a href="{{ url('/up') }}"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800 dark:focus:ring-offset-slate-900">
                    {{ __('installer.completion_health_check') }}
                </a>
            </div>
        </div>

        <div class="mt-8 border-t border-slate-200 pt-6 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">
                {{ __('installer.completion_security_title') }}
            </h3>
            <ul class="mt-3 space-y-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                <li class="flex gap-2"><span class="text-emerald-600 dark:text-emerald-400" aria-hidden="true">✓</span><span>{{ __('installer.security_note') }}</span></li>
                <li class="flex gap-2"><span class="text-emerald-600 dark:text-emerald-400" aria-hidden="true">✓</span><span>{{ __('installer.completion_https_note') }}</span></li>
                <li class="flex gap-2"><span class="text-emerald-600 dark:text-emerald-400" aria-hidden="true">✓</span><span>{{ __('installer.completion_backup_note') }}</span></li>
                <li class="flex gap-2"><span class="text-emerald-600 dark:text-emerald-400" aria-hidden="true">✓</span><span>{{ __('installer.completion_credentials_note') }}</span></li>
            </ul>
        </div>
    </section>
@endsection
