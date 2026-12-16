<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('Select domain members')"
            :description="__('Choose the members who should receive this domain message.')"
            :eyebrow="__('Domain messaging')"
        />

        <x-ui.panel>
            <form method="GET" action="{{ route('group.editmessage') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="groupid" value="{{ $groupid }}">

                <x-responsive-table :label="__('Domain members')">
                    <table class="min-w-full divide-y divide-[var(--ui-border)] text-sm">
                        <thead class="bg-[var(--ui-surface-muted)]">
                            <tr>
                                <th scope="col" class="w-12 px-4 py-3 text-left">
                                    <input type="checkbox" id="select-all"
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
@endsection

<script>
    // Select/Deselect all checkboxes
    document.getElementById('select-all').addEventListener('click', function (event) {
        const checkboxes = document.querySelectorAll('input[name="selected_users[]"]');
        checkboxes.forEach(cb => cb.checked = event.target.checked);
    });
</script>
