<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025  
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */
?>

@extends('layouts.admin')
@section('admin-breadcrumb', __('dashboard.plugins'))

@section('admin-content')
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition-colors duration-200 dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        <h1 class="mb-6 text-xl font-bold tracking-tight text-slate-950 dark:text-white">{{ __('plugin.Plugin Manager') }} </h1>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[48rem] border-collapse border border-slate-200 dark:border-slate-700">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800">
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.Name') }}</th>
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.type') }}</th>    
                            
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.Version') }}</th>
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.Status') }}</th>
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.Dependencies') }}</th>
                        <th
                            class="p-3 text-left text-gray-800 dark:text-gray-300 border-b border-gray-300 dark:border-gray-600">
                            {{ __('plugin.Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plugins as $plugin)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors duration-150">
                            <td class="p-3 text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                                {{ $plugin['name'] }}</td>
                            <td class="p-3 text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                                {{ $plugin['type'] }}</td>
                            <td class="p-3 text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                                {{ $plugin['version'] }}</td>
                            <td class="p-3 border-b border-gray-200 dark:border-gray-700">
                                <span
                                    class="{{ $plugin['enabled'] ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                                    {{ $plugin['enabled'] ? 'Enabled' : 'Disabled' }}
                                </span>
                                  @if($plugin['type'] == "theme")
                                  <span
                                    class="{{ $plugin['activated'] ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                                    {{ $plugin['activated'] ? 'activated' : 'deactivated' }}
                                </span>
                                  @endif
 
                            </td>
                            <td class="p-3 border-b border-gray-200 dark:border-gray-700">
                                <pre
                                    class="text-xs bg-gray-100 dark:bg-gray-800 p-2 rounded text-gray-700 dark:text-gray-300">{{ json_encode($plugin['dependencies'], JSON_PRETTY_PRINT) }}</pre>
                            </td>
                            <td class="p-3 border-b border-gray-200 dark:border-gray-700">
                                @if( $plugin['name'] != "DefaultTheme")
                                <form action="{{ route('admin.plugins.toggle', $plugin['name']) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="text-blue-600 dark:text-blue-400 hover:underline mr-2">
                                        {{ $plugin['enabled'] ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                                @endif
                                @if($plugin['enabled'])
                                @if($plugin['type'] == "theme")
                                @if(!$plugin['activated'])
                                <form action="{{ route('admin.plugins.switch') }}" method="POST">
                                @csrf
                                <input type="hidden" name="theme" value="{{ $plugin['name'] }}">
                                <button type="submit" class="text-blue-600 dark:text-blue-400 hover:underline mr-2">
                                                {{ __('plugin.Activate') }}    
                                 
                                </button>
                                </form>
                                @endif
                                @endif
                                @endif
                                @if( $plugin['name'] != "DefaultTheme")
                                  @if(!$plugin['enabled'])
                                <form action="{{ route('admin.plugins.destroy', $plugin['name']) }}" method="POST" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 dark:text-red-400 hover:underline">
                                        {{ __('plugin.Delete') }}
                                    </button>
                                </form>
                                @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <h2 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mt-8 mb-4">{{ __('plugin.Upload Plugin')}}</h2>
        <form action="{{ route('admin.plugins.upload') }}" method="POST" enctype="multipart/form-data"
            class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800">
            @csrf
            <div class="mb-4">
                <label class="block text-gray-700 dark:text-gray-300 mb-2">{{ __('plugin.Plugin ZIP File')}}</label>
                <input type="file" name="plugin_zip" required
                    class="block w-full text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg p-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <button type="submit"
                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 dark:bg-blue-700 dark:hover:bg-blue-600 text-white rounded transition-colors duration-200">
                {{ __('plugin.Upload ZIP')}}  
            </button>
        </form>
    </div>
@endsection