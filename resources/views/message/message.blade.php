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
            :title="__('message.messages')"
            :description="__('Your received messages and domain notifications.')"
            :eyebrow="__('Inbox')"
        />

        <x-ui.panel>
            <div class="space-y-4 sm:hidden">
                @forelse ($allMessages as $msg)
                    <article class="space-y-3 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface-muted)] p-4">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wide text-[var(--ui-text-muted)]">{{ __('message.msg_from') }}</span>
                            <div class="font-medium text-[var(--ui-text)]">{{ $msg->from_username ?? __('System') }}</div>
                        </div>
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wide text-[var(--ui-text-muted)]">{{ __('message.msg_content') }}</span>
                            <div class="break-words whitespace-normal text-[var(--ui-text)]">{{ $msg->msg_content }}</div>
                        </div>
                        @if (isset($msg->to_domainid))
                            <div>
                                <span class="text-xs font-semibold uppercase tracking-wide text-[var(--ui-text-muted)]">{{ __('message.msg_castgroupid') }}</span>
                                <div class="text-[var(--ui-text)]">{{ $msg->to_domainid }}</div>
                            </div>
                        @endif
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wide text-[var(--ui-text-muted)]">{{ __('message.msg_time') }}</span>
                            <div class="text-sm text-[var(--ui-text-muted)]">
                                @if ($lastReadTime && $msg->dtime > $lastReadTime)
                                    <span class="font-semibold text-red-600 dark:text-red-400">{{ $msg->dtime }}</span>
                                @else
                                    <span>{{ $msg->dtime }}</span>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="rounded-xl border border-dashed border-[var(--ui-border)] px-5 py-8 text-center text-sm text-[var(--ui-text-muted)]">{{ __('No messages yet.') }}</p>
                @endforelse
            </div>

            <div class="hidden sm:block">
                <x-responsive-table :label="__('Received messages')">
                    <table class="min-w-full divide-y divide-[var(--ui-border)] text-sm">
                        <thead class="bg-[var(--ui-surface-muted)]">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">{{ __('message.msg_from') }}</th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">{{ __('message.msg_content') }}</th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">{{ __('message.msg_castgroupid') }}</th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-[var(--ui-text-muted)]">{{ __('message.msg_time') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--ui-border)]">
                            @forelse ($allMessages as $msg)
                                <tr>
                                    <td class="px-4 py-3 text-[var(--ui-text)]">{{ $msg->from_username ?? __('System') }}</td>
                                    <td class="max-w-md break-words whitespace-normal px-4 py-3 text-[var(--ui-text)]">{{ $msg->msg_content }}</td>
                                    <td class="px-4 py-3 text-[var(--ui-text)]">{{ $msg->to_domainid ?? '' }}</td>
                                    <td class="px-4 py-3 text-[var(--ui-text-muted)]">
                                        @if ($lastReadTime && $msg->dtime > $lastReadTime)
                                            <span class="font-semibold text-red-600 dark:text-red-400">{{ $msg->dtime }}</span>
                                        @else
                                            <span>{{ $msg->dtime }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-[var(--ui-text-muted)]">{{ __('No messages yet.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-responsive-table>
            </div>

            <div class="mt-5 flex justify-end">
                <a href="{{ route('home') }}" class="ui-button ui-button-secondary">{{ __('Cancel') }}</a>
            </div>
        </x-ui.panel>
    </x-ui.page>
@endsection
