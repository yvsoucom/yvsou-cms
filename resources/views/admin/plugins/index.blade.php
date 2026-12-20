<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.plugins'))

@section('admin-content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('plugin.Plugin Manager')"
            :description="__('Installed application packages are not executed by Core. Runtime deployment is not yet available.')"
        />

        <x-ui.panel class="overflow-hidden p-0">
            <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('Installed application packages') }}</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ count($plugins) }} {{ __('package directories found') }}</p>
            </div>

            <x-responsive-table :label="__('Installed application packages table')">
                <table class="w-full min-w-[40rem] divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 sm:px-6">{{ __('plugin.Name') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('plugin.type') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('plugin.Version') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('Runtime') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($plugins as $plugin)
                            <tr>
                                <th scope="row" class="px-4 py-4 font-semibold text-slate-900 dark:text-slate-100 sm:px-6">
                                    {{ $plugin['name'] }}
                                </th>
                                <td class="px-4 py-4 text-slate-600 dark:text-slate-300">{{ $plugin['type'] }}</td>
                                <td class="px-4 py-4 font-mono text-xs text-slate-600 dark:text-slate-300">{{ $plugin['version'] }}</td>
                                <td class="px-4 py-4 text-slate-500 dark:text-slate-400">{{ __('Not loaded by Core; isolated runtime pending') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                                    {{ __('No application packages are installed.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-responsive-table>
        </x-ui.panel>

        <x-ui.panel class="mt-6 max-w-2xl">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('Plugin installation') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ __('Installation, activation, deactivation, and removal are unavailable until the isolated runtime deployment workflow is implemented. Core does not load plugin PHP, views, routes, filters, shortcodes, or migrations.') }}
            </p>
        </x-ui.panel>
    </x-ui.page>
@endsection
