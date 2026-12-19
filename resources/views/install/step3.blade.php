<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('content')
    @php($errors = $errors ?? new \Illuminate\Support\ViewErrorBag())
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-8">
        <header class="mb-7">
            <p class="text-sm font-medium text-indigo-600 dark:text-indigo-400">{{ __('installer.admin_setup') }}</p>
            <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white sm:text-2xl">{{ __('installer.admin_setup_title') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('installer.admin_setup_intro') }}</p>
        </header>

        @if ($errors->any())
            <div role="alert" aria-labelledby="admin-errors-title" class="mb-6 rounded-lg border border-rose-300 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
                <h3 id="admin-errors-title" class="font-semibold">{{ __('installer.admin_errors_title') }}</h3>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="admin-setup-form" method="POST" action="{{ route('install.saveAdmin') }}" class="space-y-5">
            @csrf

            <div>
                <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.admin_name') }}</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" autocomplete="name"
                    @error('name') aria-invalid="true" aria-describedby="name-error" @enderror
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                @error('name')<p id="name-error" class="mt-1.5 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.admin_email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                @error('email')<p id="email-error" class="mt-1.5 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="admin-password" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.admin_password') }}</label>
                <div class="relative">
                    <input id="admin-password" name="password" type="password" required minlength="12" maxlength="255" autocomplete="new-password"
                        @error('password')
                            aria-invalid="true" aria-describedby="password-help password-strength-label password-error"
                        @else
                            aria-describedby="password-help password-strength-label"
                        @enderror
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 pr-24 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <button type="button" data-toggle-password="admin-password"
                        data-show-label="{{ __('installer.show_password') }}" data-hide-label="{{ __('installer.hide_password') }}"
                        aria-label="{{ __('installer.show_password') }}" aria-pressed="false"
                        class="absolute inset-y-0 right-2 my-auto rounded-md px-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-indigo-300 dark:hover:bg-slate-800">
                        {{ __('installer.show_password') }}
                    </button>
                </div>
                <p id="password-help" class="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.admin_password_help') }}</p>
                <div class="mt-3">
                    <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                        <div id="password-strength-meter" class="h-full w-0 rounded-full bg-indigo-600 transition-all duration-200" role="progressbar" aria-label="{{ __('installer.password_strength') }}" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0"></div>
                    </div>
                    <p id="password-strength-label" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400" aria-live="polite"
                        data-empty="{{ __('installer.password_strength_empty') }}"
                        data-weak="{{ __('installer.password_strength_weak') }}"
                        data-fair="{{ __('installer.password_strength_fair') }}"
                        data-good="{{ __('installer.password_strength_good') }}"
                        data-strong="{{ __('installer.password_strength_strong') }}">{{ __('installer.password_strength_empty') }}</p>
                </div>
                @error('password')<p id="password-error" class="mt-1.5 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="admin-password-confirmation" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.admin_password_confirmation') }}</label>
                <div class="relative">
                    <input id="admin-password-confirmation" name="password_confirmation" type="password" required maxlength="255" autocomplete="new-password"
                        aria-describedby="password-confirmation-help"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 pr-24 text-sm text-slate-900 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <button type="button" data-toggle-password="admin-password-confirmation"
                        data-show-label="{{ __('installer.show_password') }}" data-hide-label="{{ __('installer.hide_password') }}"
                        aria-label="{{ __('installer.show_password') }}" aria-pressed="false"
                        class="absolute inset-y-0 right-2 my-auto rounded-md px-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-indigo-300 dark:hover:bg-slate-800">
                        {{ __('installer.show_password') }}
                    </button>
                </div>
                <p id="password-confirmation-help" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ __('installer.admin_password_confirmation_help') }}</p>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-200 pt-5 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.admin_password_security_note') }}</p>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                    {{ __('installer.create_admin') }}
                </button>
            </div>
        </form>
    </section>

    {{-- Password guidance is advisory and is evaluated locally in the browser only. --}}
    <script>
        (() => {
            const form = document.getElementById('admin-setup-form');
            const password = document.getElementById('admin-password');
            const confirmation = document.getElementById('admin-password-confirmation');
            const meter = document.getElementById('password-strength-meter');
            const strengthLabel = document.getElementById('password-strength-label');

            if (!form || !password || !confirmation || !meter || !strengthLabel) return;

            document.querySelectorAll('[data-toggle-password]').forEach((button) => {
                button.addEventListener('click', () => {
                    const field = document.getElementById(button.dataset.togglePassword);
                    if (!field) return;
                    const show = field.type === 'password';
                    field.type = show ? 'text' : 'password';
                    button.textContent = show ? button.dataset.hideLabel : button.dataset.showLabel;
                    button.setAttribute('aria-label', button.textContent);
                    button.setAttribute('aria-pressed', String(show));
                });
            });

            const updateStrength = () => {
                const value = password.value;
                if (!value) {
                    meter.style.width = '0%';
                    meter.setAttribute('aria-valuenow', '0');
                    strengthLabel.textContent = strengthLabel.dataset.empty;
                    return;
                }
                const checks = [
                    value.length >= 12,
                    /[a-z]/.test(value) && /[A-Z]/.test(value),
                    /\d/.test(value),
                    /[^A-Za-z0-9]/.test(value)
                ];
                const score = checks.filter(Boolean).length;
                meter.style.width = String(score * 25) + '%';
                meter.setAttribute('aria-valuenow', String(score));
                const label = score <= 1 ? 'weak' : score === 2 ? 'fair' : score === 3 ? 'good' : 'strong';
                strengthLabel.textContent = strengthLabel.dataset[label];
            };

            const validateConfirmation = () => {
                confirmation.setCustomValidity(
                    confirmation.value && confirmation.value !== password.value
                        ? @json(__('installer.password_confirmation_mismatch'))
                        : ''
                );
            };

            password.addEventListener('input', () => {
                updateStrength();
                validateConfirmation();
            });
            confirmation.addEventListener('input', validateConfirmation);
            form.addEventListener('submit', validateConfirmation);
            updateStrength();
        })();
    </script>
@endsection
