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
@endphp

<div>
    @if ($variant === 'primary')
        <x-primary-button
            type="button"
            x-data
            x-on:click="$dispatch('open-modal', '{{ $name }}')"
        >
            {{ $triggerLabel }}
        </x-primary-button>
    @else
        <x-danger-button
            type="button"
            x-data
            x-on:click="$dispatch('open-modal', '{{ $name }}')"
        >
            {{ $triggerLabel }}
        </x-danger-button>
    @endif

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
                @if ($variant === 'primary')
                    <x-primary-button>{{ $confirmLabel }}</x-primary-button>
                @else
                    <x-danger-button>{{ $confirmLabel }}</x-danger-button>
                @endif
            </div>
        </form>
    </x-modal>
</div>
