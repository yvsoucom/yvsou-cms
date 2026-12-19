<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('title', __('installer.environment_setup_title'))

@section('content')
    <section class="mx-auto max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-8">
        <div class="mb-8">
            <p class="text-sm font-semibold text-indigo-600 dark:text-indigo-400">{{ __('installer.env_setup') }}</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ __('installer.environment_setup_title') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('installer.environment_setup_intro') }}</p>
        </div>

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200" role="alert">
                <p class="font-semibold">{{ __('installer.configuration_errors_title') }}</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('install.saveEnv') }}" class="space-y-8">
            @csrf

            <section aria-labelledby="general-settings-title">
                <h3 id="general-settings-title" class="mb-4 border-b border-slate-200 pb-2 text-base font-semibold text-slate-900 dark:border-slate-700 dark:text-white">{{ __('installer.general_settings') }}</h3>
                <div class="grid gap-x-5 sm:grid-cols-2">
                    <x-install.input name="app_name" label="installer.app_name" value="yvsou-cms" required />
                    <x-install.input name="app_url" label="installer.app_url" value="http://127.0.0.1:8000" required />
                </div>

                <div class="mt-1">
                    <label for="deployment_mode" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.deployment_mode') }}</label>
                    <select name="deployment_mode" id="deployment_mode" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        <option value="web" @selected(old('deployment_mode', 'both') === 'web')>{{ __('installer.deployment_web') }}</option>
                        <option value="headless" @selected(old('deployment_mode', 'both') === 'headless')>{{ __('installer.deployment_headless') }}</option>
                        <option value="both" @selected(old('deployment_mode', 'both') === 'both')>{{ __('installer.deployment_both') }}</option>
                    </select>
                    <p class="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.deployment_mode_help') }}</p>
                </div>
            </section>

            <section aria-labelledby="database-settings-title">
                <h3 id="database-settings-title" class="mb-4 border-b border-slate-200 pb-2 text-base font-semibold text-slate-900 dark:border-slate-700 dark:text-white">{{ __('installer.database_settings') }}</h3>

                <div class="mb-5">
                    <label for="db_connection" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.Database Engine') }}</label>
                    <select name="db_connection" id="db_connection" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        <option value="mysql" @selected(old('db_connection', 'mysql') === 'mysql')>MySQL</option>
                        <option value="pgsql" @selected(old('db_connection', 'mysql') === 'pgsql')>PostgreSQL</option>
                        <option value="sqlite" @selected(old('db_connection', 'mysql') === 'sqlite')>SQLite</option>
                    </select>
                    <p id="database-engine-help" class="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.database_engine_help') }}</p>
                </div>

                <div class="mb-5">
                    <x-install.input name="db_database" label="installer.db_name" value="yvsou_cms" required />
                    <p class="-mt-3 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.database_name_help') }}</p>
                </div>

                <div id="database-server-fields" class="grid gap-x-5 sm:grid-cols-2">
                    <x-install.input name="db_host" label="installer.db_host" value="127.0.0.1" />
                    <x-install.input name="db_port" label="installer.db_port" value="3306" />
                    <x-install.input name="db_username" label="installer.db_user" value="root" />
                    <x-install.input name="db_password" label="installer.db_pass" type="password" />
                </div>
                <p id="sqlite-help" class="mt-1 hidden rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('installer.sqlite_help') }}</p>
            </section>

            <section aria-labelledby="optional-settings-title">
                <h3 id="optional-settings-title" class="mb-4 border-b border-slate-200 pb-2 text-base font-semibold text-slate-900 dark:border-slate-700 dark:text-white">{{ __('installer.optional_settings') }}</h3>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label for="is_adminsp" class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm transition hover:border-indigo-300 dark:border-slate-700 dark:hover:border-indigo-700">
                        <input type="checkbox" name="is_adminsp" id="is_adminsp" value="1" @checked(old('is_adminsp')) class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-slate-700 dark:text-slate-200">{{ __('installer.admin_super') }}</span>
                    </label>
                    <label for="is_blockbot" class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm transition hover:border-indigo-300 dark:border-slate-700 dark:hover:border-indigo-700">
                        <input type="checkbox" name="is_blockbot" id="is_blockbot" value="1" @checked(old('is_blockbot')) class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-slate-700 dark:text-slate-200">{{ __('installer.blockbot') }}</span>
                    </label>
                    <label for="websocket_enabled" class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm transition hover:border-indigo-300 dark:border-slate-700 dark:hover:border-indigo-700">
                        <input type="checkbox" name="websocket_enabled" id="websocket_enabled" value="1" @checked(old('websocket_enabled')) class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-slate-700 dark:text-slate-200">{{ __('installer.websocket enabled') }}</span>
                    </label>
                </div>

                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="default_lang" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.choose_default_language') }}</label>
                        <select name="default_lang" id="default_lang" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-900">
                            <option value="en" @selected(old('default_lang', 'en') === 'en')>{{ __('installer.lang_en') }}</option>
                            <option value="zh" @selected(old('default_lang', 'en') === 'zh')>{{ __('installer.lang_zh') }}</option>
                            <option value="ja" @selected(old('default_lang', 'en') === 'ja')>{{ __('installer.lang_ja') }}</option>
                            <option value="fr" @selected(old('default_lang', 'en') === 'fr')>{{ __('installer.lang_fr') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="lang_set" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.choose_languages') }}</label>
                        @php($selectedLanguages = old('lang_set', ['en']))
                        <select name="lang_set[]" id="lang_set" multiple size="4" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-900">
                            <option value="en" @selected(in_array('en', $selectedLanguages, true))>{{ __('installer.lang_en') }}</option>
                            <option value="zh" @selected(in_array('zh', $selectedLanguages, true))>{{ __('installer.lang_zh') }}</option>
                            <option value="ja" @selected(in_array('ja', $selectedLanguages, true))>{{ __('installer.lang_ja') }}</option>
                            <option value="fr" @selected(in_array('fr', $selectedLanguages, true))>{{ __('installer.lang_fr') }}</option>
                        </select>
                        <p class="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('installer.languages_help') }}</p>
                    </div>
                </div>
            </section>

            <div class="flex justify-end border-t border-slate-200 pt-5 dark:border-slate-700">
                <button type="submit" class="inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 hover:bg-indigo-700 sm:w-auto dark:focus:ring-offset-slate-900">
                    {{ __('installer.continue_to_database') }}
                </button>
            </div>
        </form>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const engine = document.getElementById('db_connection');
            const host = document.getElementById('db_host');
            const port = document.getElementById('db_port');
            const username = document.getElementById('db_username');
            const password = document.getElementById('db_password');
            const sqliteHelp = document.getElementById('sqlite-help');
            const databaseName = document.getElementById('db_database');

            const updateDatabaseFields = () => {
                const selectedEngine = engine.value;
                const isSqlite = selectedEngine === 'sqlite';
                const isPostgres = selectedEngine === 'pgsql';

                [host, port, username, password].forEach((field) => {
                    field.disabled = isSqlite;
                    field.closest('div')?.classList.toggle('opacity-50', isSqlite);
                });

                if (selectedEngine === 'mysql' && (!port.value || port.value === '5432')) {
                    port.value = '3306';
                } else if (isPostgres && (!port.value || port.value === '3306')) {
                    port.value = '5432';
                }

                if (isSqlite && (!databaseName.value || databaseName.value === 'yvsou_cms')) {
                    databaseName.value = 'database.sqlite';
                } else if (!isSqlite && databaseName.value === 'database.sqlite') {
                    databaseName.value = 'yvsou_cms';
                }

                sqliteHelp.classList.toggle('hidden', !isSqlite);
            };

            engine.addEventListener('change', updateDatabaseFields);
            updateDatabaseFields();
        });
    </script>
@endsection
