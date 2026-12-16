<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props([
    'type' => 'info',
    'title' => null,
])

@php
    $styles = [
        'info' => ['border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-100', 'status'],
        'success' => ['border-green-200 bg-green-50 text-green-900 dark:border-green-800 dark:bg-green-950/60 dark:text-green-100', 'status'],
        'warning' => ['border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-100', 'alert'],
        'error' => ['border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-100', 'alert'],
    ];
    [$style, $role] = $styles[$type] ?? $styles['info'];
@endphp

<div {{ $attributes->class(['rounded-lg border px-4 py-3 text-sm', $style]) }} role="{{ $role }}" aria-live="{{ $role === 'alert' ? 'assertive' : 'polite' }}">
    @if ($title)
        <p class="mb-1 font-semibold">{{ $title }}</p>
    @endif
    <div>{{ $slot }}</div>
</div>
