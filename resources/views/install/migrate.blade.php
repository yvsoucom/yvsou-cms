{{-- SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd. --}}
{{-- SPDX-FileContributor: Lican Huang --}}
{{-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary --}}
@extends('layouts.install')

@section('title', __('installer.title') . ' — ' . __('installer.migrating', [], 'en'))

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-10"
             aria-labelledby="migration-title">
        <div class="mb-8 flex items-center justify-between gap-4">
            <span class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">YVSOU CMS</span>
            <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                {{ __('installer.Step 3') }}
            </span>
        </div>

        <div class="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
            <svg id="migration-spinner" class="h-9 w-9 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
            </svg>
            <svg id="migration-error-icon" class="hidden h-9 w-9 text-red-600 dark:text-red-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0Z"></path>
            </svg>
        </div>

        <div class="text-center">
            <h2 id="migration-title" class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                {{ __('installer.Preparing your database') }}
            </h2>
            <p class="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-600 dark:text-slate-300">
                {{ __('installer.Please keep this page open while YVSOU CMS creates or updates the database tables. This may take a few moments.') }}
            </p>
        </div>

        <div class="mt-8 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/60">
            <p id="status" class="text-center text-sm font-medium text-slate-700 dark:text-slate-200" role="status" aria-live="polite">
                {{ __('installer.Running database migrations. Please wait…') }}
            </p>
            <p id="migration-error" class="mt-3 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200" role="alert"></p>
        </div>

        <div class="mt-7 flex flex-col items-center gap-3">
            <button id="retry-migration" type="button"
                    class="hidden rounded-lg bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                {{ __('installer.Try migration again') }}
            </button>
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('installer.Do not close or refresh this page while the migration is running.') }}</p>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const status = document.getElementById('status');
            const errorMessage = document.getElementById('migration-error');
            const spinner = document.getElementById('migration-spinner');
            const errorIcon = document.getElementById('migration-error-icon');
            const retryButton = document.getElementById('retry-migration');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

            const setRunning = () => {
                status.textContent = @json(__('installer.Running database migrations. Please wait…'));
                errorMessage.classList.add('hidden');
                retryButton.classList.add('hidden');
                spinner.classList.remove('hidden');
                errorIcon.classList.add('hidden');
                retryButton.disabled = true;
            };

            const setFailed = (message) => {
                status.textContent = @json(__('installer.Database migration could not be completed.'));
                errorMessage.textContent = message;
                errorMessage.classList.remove('hidden');
                spinner.classList.add('hidden');
                errorIcon.classList.remove('hidden');
                retryButton.disabled = false;
                retryButton.classList.remove('hidden');
            };

            const runMigration = async () => {
                setRunning();

                try {
                    const response = await fetch(@json(route('install.runMigrate')), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        credentials: 'same-origin'
                    });

                    const data = await response.json().catch(() => ({}));

                    if (!response.ok || data.success !== true) {
                        throw new Error(data.message || @json(__('installer.The server returned an unexpected response. Please review the application log.')));
                    }

                    if (typeof data.redirect !== 'string' || data.redirect.length === 0) {
                        throw new Error(@json(__('installer.Migration completed, but the next installation page could not be opened.')));
                    }

                    status.textContent = @json(__('installer.Database migration completed. Redirecting…'));
                    window.location.assign(data.redirect);
                } catch (error) {
                    setFailed(error instanceof Error ? error.message : @json(__('installer.An unexpected error occurred. Please try again.')));
                }
            };

            retryButton.addEventListener('click', runMigration);
            runMigration();
        });
    </script>
@endsection
