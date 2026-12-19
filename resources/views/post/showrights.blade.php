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
@extends('layouts.app')

@section('content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('right.Manage Rights for Post') . ': ' . $post->id"
            :description="__('right.in Group') . ' ' . $groupid"
        />

        @if (session('success'))
            <x-alert type="success">{{ session('success') }}</x-alert>
        @endif

        <x-ui.panel>
        <div class="ui-table-scroll">
            <table class="min-w-full border-collapse">
                    <tr>
                        <th class="text-left px-4 py-3">{{__('right.Role')}}</th>
                        <th class="text-left px-4 py-3 dark:text-gray-300">{{__('right.Audit')}}</th>
                        <th class="text-left px-4 py-3 dark:text-gray-300">{{__('right.Read')}}</th>
                        <th class="text-left px-4 py-3 dark:text-gray-300">{{__('right.Write')}}</th>
                        <th class="text-left px-4 py-3 dark:text-gray-300">{{__('right.Execute')}}</th>
                        <th class="text-left px-4 py-3 dark:text-gray-300">{{__('right.action')}}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($rights as $role)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <form method="POST" action="{{ route('post.file-rights.update', $post->id) }}">
                                @csrf
                                <input type="hidden" name="groupid" value="{{ $groupid }}">
                                <input type="hidden" name="role_key" value="{{ $role['key'] }}">
                                <input type="hidden" name="charorder" value="{{ $role['index'] }}">

                                <td class="p-4">{{__('right.'.$role['label'])}}</td>

                                @php
                                    $value = hexdec($role['value'] ?? '0');
                                @endphp

                                <td class="p-4">
                                    <label class="inline-flex items-center mr-4">
                                        <input type="radio" name="maudit" value="1" {{ ($value >> 3) & 1 ? 'checked' : '' }} 
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">Yes</span>
                                    </label>
                                    <label class="inline-flex items-center">
                                        <input type="radio" name="maudit" value="0" {{ ((($value >> 3) & 1) == 0) ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">No</span>
                                    </label>
                                </td>
                                <td class="p-4">
                                    <label class="inline-flex items-center mr-4">
                                        <input type="radio" name="mread" value="1" {{ ($value >> 2) & 1 ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">Yes</span>
                                    </label>
                                    <label class="inline-flex items-center">
                                        <input type="radio" name="mread" value="0" {{ ((($value >> 2) & 1) == 0) ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">No</span>
                                    </label>
                                </td>
                                <td class="p-4">
                                    <label class="inline-flex items-center mr-4">
                                        <input type="radio" name="mwrite" value="1" {{ ($value >> 1) & 1 ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">Yes</span>
                                    </label>
                                    <label class="inline-flex items-center">
                                        <input type="radio" name="mwrite" value="0" {{ ((($value >> 1) & 1) == 0) ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">No</span>
                                    </label>
                                </td>
                                <td class="p-4">
                                    <label class="inline-flex items-center mr-4">
                                        <input type="radio" name="mexecute" value="1" {{ ($value >> 0) & 1 ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">Yes</span>
                                    </label>
                                    <label class="inline-flex items-center">
                                        <input type="radio" name="mexecute" value="0" {{ ((($value >> 0) & 1) == 0) ? 'checked' : '' }}
                                               class="text-blue-600 dark:text-blue-400 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-700">
                                        <span class="ml-2 dark:text-gray-300">No</span>
                                    </label>
                                </td>
                                <td class="p-4">
                                    <button type="submit" 
                                            class="ui-button ui-button-primary">
                                        {{__('right.save')}}
                                    </button>
                                </td>
                            </form>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </x-ui.panel>
    </x-ui.page>
@endsection 