<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.plugins'))

@section('admin-content')
    <x-ui.page>
    <x-admin.page-heading
        :title="__('plugin.Plugin Manager')"
        :description="__('Review installed extensions, manage their status, and upload a plugin package.')"
    />

    @if (session('success'))
        <x-alert type="success" class="mb-5">{{ session('success') }}</x-alert>
    @endif
    <x-form-error-summary />

    <x-ui.panel class="overflow-hidden p-0">
        <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800 sm:px-6">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('Installed plugins') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ count($plugins) }} {{ __('plugins registered') }}</p>
        </div>

        <x-responsive-table :label="__('Installed plugins table')">
            <table class="w-full min-w-[52rem] divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70 dark:text-slate-400">
                    <tr>
                        <th scope="col" class="px-4 py-3 sm:px-6">{{ __('plugin.Name') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('plugin.type') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('plugin.Version') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('plugin.Status') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('plugin.Dependencies') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('plugin.Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($plugins as $plugin)
                        <tr class="align-top transition hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                            <th scope="row" class="px-4 py-4 font-semibold text-slate-900 dark:text-slate-100 sm:px-6">
                                {{ $plugin['name'] }}
                            </th>
                            <td class="px-4 py-4 text-slate-600 dark:text-slate-300">{{ $plugin['type'] }}</td>
                            <td class="px-4 py-4 font-mono text-xs text-slate-600 dark:text-slate-300">{{ $plugin['version'] }}</td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap gap-1.5">
                                    <span @class(['inline-flex rounded-full px-2 py-1 text-xs font-semibold', 'bg-green-50 text-green-700 dark:bg-green-950/50 dark:text-green-300' => $plugin['enabled'], 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => !$plugin['enabled']])>
                                        {{ !empty($plugin['legacy_enabled_flag']) ? __('Legacy activation marker — inactive') : __('Disabled') }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                <pre class="max-w-xs overflow-x-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ json_encode($plugin['dependencies'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex min-w-28 flex-col items-start gap-2">
                                    @if ($plugin['name'] !== 'DefaultTheme' && !empty($plugin['legacy_enabled_flag']))
                                        <form action="{{ route('admin.plugins.toggle', $plugin['name']) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="text-sm font-semibold text-amber-700 hover:underline dark:text-amber-300">
                                                {{ __('Clear legacy activation marker') }}
                                            </button>
                                        </form>
                                    @elseif ($plugin['name'] !== 'DefaultTheme')
                                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ __('Activation unavailable until isolated runtime support is installed.') }}</span>
                                    @endif

                                    @if ($plugin['name'] !== 'DefaultTheme' && !$plugin['enabled'] && empty($plugin['legacy_enabled_flag']))
                                        <x-confirm-dialog
                                            :name="'plugin-delete-' . md5($plugin['name'])"
                                            :action="route('admin.plugins.destroy', $plugin['name'])"
                                            method="DELETE"
                                            :title="__('plugin.Delete')"
                                            :message="__('Are you sure you want to permanently delete this plugin?')"
                                            :trigger-label="__('plugin.Delete')"
                                            :confirm-label="__('plugin.Delete')"
                                        />
                                    @endif

                                    @if ($plugin['type'] === 'plugin')
                                        <details class="mt-2 w-full max-w-sm rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                            <summary class="cursor-pointer text-sm font-semibold text-slate-700 dark:text-slate-200">
                                                {{ __('Runtime preference') }} · {{ $plugin['requested_runtime_driver'] ? ucfirst($plugin['requested_runtime_driver']) : __('Not selected') }}
                                            </summary>
                                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                                {{ __('Choose the desired execution driver. This saves a preference only; it does not install software, create an instance, or prove that the server supports the driver. Plugin activation remains blocked until a trusted supervisor verifies isolation and health.') }}
                                            </p>
                                            <form action="{{ route('admin.plugins.runtime', $plugin['name']) }}" method="POST" class="mt-3 space-y-2">
                                                @csrf
                                                <label class="block text-xs font-medium" for="plugin-runtime-driver-{{ $plugin['name'] }}">{{ __('Runtime driver') }}</label>
                                                <select id="plugin-runtime-driver-{{ $plugin['name'] }}" name="driver" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                    <option value="process" @selected($plugin['requested_runtime_driver'] === 'process')>{{ __('Lightweight Linux process (systemd)') }}</option>
                                                    <option value="podman" @selected($plugin['requested_runtime_driver'] === 'podman')>{{ __('Podman (OCI)') }}</option>
                                                    <option value="docker" @selected($plugin['requested_runtime_driver'] === 'docker')>{{ __('Docker (OCI)') }}</option>
                                                </select>
                                                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white dark:bg-slate-100 dark:text-slate-900">
                                                    {{ __('Save runtime preference') }}
                                                </button>
                                            </form>
                                            <p class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-300">
                                                {{ __('Instance status: unavailable — no verified supervisor is connected.') }}
                                            </p>
                                        </details>

                                        <details class="mt-2 w-full max-w-sm rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                            <summary class="cursor-pointer text-sm font-semibold text-slate-700 dark:text-slate-200">
                                                {{ __('Dedicated database') }} · {{ $plugin['database_reconfirmation_required'] ? __('Reconfirmation required') : ($plugin['database_configured'] ? __('Configured') : __('Not configured')) }}
                                            </summary>
                                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                                {{ __('Saving these settings does not start a plugin runtime or verify connectivity. The isolated runtime must create and own the SQLite file. For MySQL, first create a separate database and a restricted database user for this plugin.') }}
                                            </p>
                                            @if (!empty($plugin['database_reconfirmation_required']))
                                                <p class="mt-2 rounded-md bg-amber-50 p-2 text-xs font-medium text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                                    {{ __('Credentials were retained after code removal or replacement, but are not available to the new package until an administrator saves the database configuration again.') }}
                                                </p>
                                            @endif
                                            <form action="{{ route('admin.plugins.database', $plugin['name']) }}" method="POST" class="mt-3 space-y-2">
                                                @csrf
                                                <label class="block text-xs font-medium" for="plugin-db-driver-{{ $plugin['name'] }}">{{ __('Database driver') }}</label>
                                                <select id="plugin-db-driver-{{ $plugin['name'] }}" name="driver" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                    <option value="sqlite">SQLite</option>
                                                    <option value="mysql">MySQL / MariaDB</option>
                                                </select>
                                                <input name="host" type="text" maxlength="255" placeholder="{{ __('MySQL host') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                <input name="port" type="number" min="1" max="65535" value="3306" placeholder="{{ __('MySQL port') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                <input name="database" type="text" maxlength="64" placeholder="{{ __('Dedicated database name') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                <input name="username" type="text" maxlength="128" autocomplete="off" placeholder="{{ __('Dedicated database username') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                <input name="password" type="password" maxlength="4096" autocomplete="new-password" placeholder="{{ __('Database password') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white dark:bg-slate-100 dark:text-slate-900">
                                                    {{ __('Save database configuration') }}
                                                </button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                                {{ __('No plugins are currently installed.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-responsive-table>
    </x-ui.panel>

    @if (!empty($orphanedDatabasePlugins))
        <x-ui.panel class="mt-6">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('Preserved database configurations') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ __('These encrypted connection records belong to plugins whose code is no longer installed. Plugin-owned database files and data are preserved. Credentials require administrator reconfirmation before a future package can use them; Core does not connect to these databases.') }}
            </p>
            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-700 dark:text-slate-300">
                @foreach ($orphanedDatabasePlugins as $orphanedPlugin)
                    <li><code>{{ $orphanedPlugin }}</code></li>
                @endforeach
            </ul>
        </x-ui.panel>
    @endif

    <x-ui.panel class="mt-6 max-w-2xl">
        <div class="mb-5">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('plugin.Upload Plugin') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Upload a plugin package in ZIP format.') }}</p>
        </div>

        <form action="{{ route('admin.plugins.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <x-form-field id="plugin_zip" :label="__('plugin.Plugin ZIP File')" error-key="plugin_zip" :required="true">
                <input id="plugin_zip" type="file" name="plugin_zip" accept=".zip,application/zip" required
                    class="block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-700 file:mr-4 file:border-0 file:bg-slate-100 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:file:bg-slate-700 dark:file:text-slate-100">
            </x-form-field>
            <div class="flex justify-end border-t border-slate-100 pt-4 dark:border-slate-800">
                <x-primary-button type="submit">{{ __('plugin.Upload ZIP') }}</x-primary-button>
            </div>
        </form>
    </x-ui.panel>
    </x-ui.page>
@endsection
