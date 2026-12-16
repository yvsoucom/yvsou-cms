<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-8">
        <div class="mb-7">
            <p class="text-sm font-medium text-indigo-600 dark:text-indigo-400">{{ __('installer.env_setup') }}</p>
            <h2 class="mt-1 text-xl font-bold sm:text-2xl">{{ __('installer.title') }}</h2>
        </div>

        <form method="POST" action="{{ route('install.saveEnv') }}" class="space-y-7">
            @csrf

            <section>
                <h3 class="mb-4 border-b border-slate-200 pb-2 text-base font-semibold dark:border-slate-700">{{ __('installer.env_setup') }}</h3>
                <div class="grid gap-x-5 sm:grid-cols-2">
                    <x-install.input name="app_name" label="installer.app_name" value="yvsou-cms" />
                    <x-install.input name="app_url" label="installer.app_url" value="http://127.0.0.1:8000" />
                </div>

                <div class="mb-5">
                    <label for="db_connection" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.Database Engine') }}</label>
                    <select name="db_connection" id="db_connection" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-900">
                        <option value="mysql">MySQL</option>
                        <option value="pgsql">PostgreSQL</option>
                        <option value="sqlite">SQLite</option>
                    </select>
                </div>

                <div class="grid gap-x-5 sm:grid-cols-2">
                    <x-install.input name="db_host" label="installer.db_host" value="127.0.0.1" />
                    <x-install.input name="db_port" label="installer.db_port" value="3306" />
                    <x-install.input name="db_database" label="installer.db_name" />
                    <x-install.input name="db_username" label="installer.db_user" />
                    <x-install.input name="db_password" label="installer.db_pass" type="password" />
                </div>
            </section>

            <section>
                <h3 class="mb-4 border-b border-slate-200 pb-2 text-base font-semibold dark:border-slate-700">{{ __('installer.custom_config') }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label for="is_adminsp" class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                        <input type="checkbox" name="is_adminsp" id="is_adminsp" value="1" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>{{ __('installer.admin_super') }}</span>
                    </label>
                    <label for="is_blockbot" class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                        <input type="checkbox" name="is_blockbot" id="is_blockbot" value="1" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>{{ __('installer.blockbot') }}</span>
                    </label>
                    <label for="websocket_enabled" class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                        <input type="checkbox" name="websocket_enabled" id="websocket_enabled" value="1" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>{{ __('installer.websocket enabled') }}</span>
                    </label>
                </div>

                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="default_lang" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.choose_default_language') }}</label>
                        <select name="default_lang" id="default_lang" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-900">
                            <option value="en">🇺🇸 English</option>
                            <option value="zh">🇨🇳 中文</option>
                            <option value="ja">🇯🇵 日本語</option>
                            <option value="fr">🇫🇷 Français</option>
                        </select>
                    </div>
                    <div>
                        <label for="lang_set" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('installer.choose_languages') }}</label>
                        <select name="lang_set[]" id="lang_set" multiple class="block h-40 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-900">
                            <option value="en">🇺🇸 English</option>
                            <option value="zh">🇨🇳 中文</option>
                            <option value="ja">🇯🇵 日本語</option>
                            <option value="fr">🇫🇷 Français</option>
                        </select>
                    </div>
                </div>
            </section>

            <div class="flex justify-end border-t border-slate-200 pt-5 dark:border-slate-700">
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                    {{ __('installer.create_config') }}
                </button>
            </div>
        </form>
    </section>

    <script>
        document.getElementById('db_connection').addEventListener('change', function () {
            const hostInput = document.getElementById('db_host');
            const portInput = document.getElementById('db_port');
            const dbusernameInput = document.getElementById('db_username');
            const dbpasswordInput = document.getElementById('db_password');
            switch (this.value) {
                case 'mysql':
                    portInput.value = 3306;
                    portInput.disabled = false;
                    hostInput.disabled = false;
                    dbusernameInput.disabled = false;
                    dbpasswordInput.disabled = false;
                    break;
                case 'pgsql':
                    portInput.value = 5432;
                    portInput.disabled = false;
                    hostInput.disabled = false;
                    dbusernameInput.disabled = false;
                    dbpasswordInput.disabled = false;
                    break;
                case 'sqlite':
                    portInput.value = '';
                    portInput.disabled = true;
                    hostInput.value = '';
                    hostInput.disabled = true;
                    dbusernameInput.value = '';
                    dbusernameInput.disabled = true;
                    dbpasswordInput.value = '';
                    dbpasswordInput.disabled = true;
                    break;
            }
        });
    </script>
@endsection

    document.getElementById('db_connection').addEventListener('change', function () {
        const hostInput = document.getElementById('db_host');
        const portInput = document.getElementById('db_port');
        const dbusernameInput = document.getElementById('db_username');
        const dbpasswordInput = document.getElementById('db_password');
        switch (this.value) {
            case 'mysql':
                portInput.value = 3306;
                portInput.disabled = false;
                hostInput.disabled = false;
                dbusernameInput.disabled = false;
                dbpasswordInput.disabled = false;
                break;
            case 'pgsql':
                portInput.value = 5432;
                portInput.disabled = false;
                hostInput.disabled = false;
                dbusernameInput.disabled = false;
                dbpasswordInput.disabled = false;
                break;
            case 'sqlite':
                portInput.value = '';
                portInput.disabled = true;
                hostInput.value = '';
                hostInput.disabled = true;
                dbusernameInput.value = '';
                dbusernameInput.disabled = true;
                dbpasswordInput.value = '';
                dbpasswordInput.disabled = true;
                break;
        }
    });
</script>
