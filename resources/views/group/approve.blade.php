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
            :title="__('Approve domain members')"
            :description="__('Select the users whose membership requests should be approved.')"
            :eyebrow="__('Domain membership')"
        />

        <x-ui.panel>
            <form method="POST" action="{{ route('group.storeapprove') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="groupid" value="{{ $groupid }}">

                <x-responsive-table :label="__('Pending domain members')">
                    <table class="min-w-full divide-y divide-[var(--ui-border)] text-sm">
                        <thead class="bg-[var(--ui-surface-muted)]">
                            <tr>
                                <th scope="col" class="w-12 px-4 py-3 text-left">
                                    <input type="checkbox" id="select-all"
                                        aria-label="{{ __('Select all users') }}"
                                        class="h-4 w-4 rounded border-[var(--ui-border)] text-[var(--ui-accent)]">
                                </th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">
                                    {{ __('domain.User ID') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">
                                    {{ __('domain.Name') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">
                                    {{ __('domain.Email') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--ui-border)]">
                            @foreach ($users as $user)
                                <tr class="hover:bg-[var(--ui-surface-muted)]">
                                    <td class="px-4 py-3">
                                        <input type="checkbox" name="selected_users[]" value="{{ $user->id }}"
                                            aria-label="{{ __('Select user :name', ['name' => $user->name]) }}"
                                            class="h-4 w-4 rounded border-[var(--ui-border)] text-[var(--ui-accent)]">
                                    </td>
                                    <td class="px-4 py-3 text-[var(--ui-text)]">{{ $user->id }}</td>
                                    <td class="px-4 py-3 font-medium text-[var(--ui-text)]">{{ $user->name }}</td>
                                    <td class="px-4 py-3 text-[var(--ui-text-muted)]">{{ $user->email }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-responsive-table>

                <div class="flex justify-end">
                    <x-primary-button>{{ __('domain.Submit Selected') }}</x-primary-button>
                </div>
            </form>
        </x-ui.panel>
    </x-ui.page>

    <script>
        const selectAll = document.getElementById('select-all');
        if (selectAll) {
            selectAll.addEventListener('change', function (event) {
                const checkboxes = document.querySelectorAll('input[name="selected_users[]"]');
                checkboxes.forEach(checkbox => {
                    checkbox.checked = event.target.checked;
                });
            });
        }
    </script>
@endsection
