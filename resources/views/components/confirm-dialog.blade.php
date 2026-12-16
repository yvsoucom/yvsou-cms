<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props([
    'name',
    'action',
    'title',
    'message',
    'triggerLabel',
    'confirmLabel' => __('Confirm'),
    'cancelLabel' => __('Cancel'),
    'method' => 'POST',
    'variant' => 'danger',
])

@php
    $httpMethod = strtoupper($method);
    $buttonClass = $variant === 'primary'
        ? 'bg-blue-600 text-white hover:bg-blue-700 focus:ring-blue-500'
        : 'bg-rose-600 text-white hover:bg-rose-700 focus:ring-rose-500';
@endphp

<div>
    <button
        type="button"
        x-data
        x-on:click="$dispatch('open-modal', '{{ $name }}')"
        class="inline-flex min-h-10 items-center justify-center rounded-lg border border-transparent px-4 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-2 {{ $buttonClass }}"
    >
        {{ $triggerLabel }}
    </button>

    <x-modal :name="$name" :aria-label="$title" focusable>
        <form method="POST" action="{{ $action }}" class="space-y-5 bg-white p-6 text-slate-900 dark:bg-slate-900 dark:text-slate-100">
            @csrf
            @if ($httpMethod !== 'POST')
                @method($httpMethod)
            @endif
            {{ $fields ?? '' }}

            <div>
                <h2 class="text-lg font-semibold">{{ $title }}</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $message }}</p>
            </div>

            <div class="flex flex-wrap justify-end gap-3">
                <x-secondary-button type="button" x-on:click="$dispatch('close-modal', '{{ $name }}')">
                    {{ $cancelLabel }}
                </x-secondary-button>
                <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-2 {{ $buttonClass }}">
                    {{ $confirmLabel }}
                </button>
            </div>
        </form>
    </x-modal>
</div>
