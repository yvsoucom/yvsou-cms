<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.plugins'))

@section('admin-content')
    <x-admin.page-heading
        :title="__('plugin.Plugin Manager')"
        :description="__('Review installed extensions, manage their status, and upload a plugin package.')"
    />

    @if (session('success'))
        <div role="status" class="mb-5 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200">
            {{ session('success') }}
        </div>
    @endif

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800 sm:px-6">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('Installed plugins') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ count($plugins) }} {{ __('plugins registered') }}</p>
        </div>

        <div class="overflow-x-auto">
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
                                        {{ $plugin['enabled'] ? __('Enabled') : __('Disabled') }}
                                    </span>
                                    @if ($plugin['type'] === 'theme')
                                        <span @class(['inline-flex rounded-full px-2 py-1 text-xs font-semibold', 'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300' => $plugin['activated'], 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => !$plugin['activated']])>
                                            {{ $plugin['activated'] ? __('Active theme') : __('Inactive theme') }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                <pre class="max-w-xs overflow-x-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ json_encode($plugin['dependencies'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex min-w-28 flex-col items-start gap-2">
                                    @if ($plugin['name'] !== 'DefaultTheme')
                                        <form action="{{ route('admin.plugins.toggle', $plugin['name']) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">
                                                {{ $plugin['enabled'] ? __('Disable') : __('Enable') }}
                                            </button>
                                        </form>
                                    @endif

                                    @if ($plugin['enabled'] && $plugin['type'] === 'theme' && !$plugin['activated'])
                                        <form action="{{ route('admin.plugins.switch') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="theme" value="{{ $plugin['name'] }}">
                                            <button type="submit" class="text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">
                                                {{ __('plugin.Activate') }}
                                            </button>
                                        </form>
                                    @endif

                                    @if ($plugin['name'] !== 'DefaultTheme' && !$plugin['enabled'])
                                        <form action="{{ route('admin.plugins.destroy', $plugin['name']) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-semibold text-red-600 hover:underline dark:text-red-400">
                                                {{ __('plugin.Delete') }}
                                            </button>
                                        </form>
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
        </div>
    </section>

    <section class="mt-6 max-w-2xl rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        <div class="mb-5">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ __('plugin.Upload Plugin') }}</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Upload a plugin package in ZIP format.') }}</p>
        </div>

        <form action="{{ route('admin.plugins.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label for="plugin_zip" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">{{ __('plugin.Plugin ZIP File') }}</label>
                <input id="plugin_zip" type="file" name="plugin_zip" accept=".zip,application/zip" required
                    class="block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-700 file:mr-4 file:border-0 file:bg-slate-100 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:file:bg-slate-700 dark:file:text-slate-100">
                @error('plugin_zip')
                    <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex justify-end border-t border-slate-100 pt-4 dark:border-slate-800">
                <button type="submit" class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                    {{ __('plugin.Upload ZIP') }}
                </button>
            </div>
        </form>
    </section>
@endsection
