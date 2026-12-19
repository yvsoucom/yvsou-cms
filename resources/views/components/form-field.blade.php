<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props(['id', 'label', 'errorKey' => null, 'required' => false, 'hint' => null])

<div {{ $attributes->class(['ui-form-field']) }}>
    <label for="{{ $id }}" class="ui-form-label">
        {{ $label }}
        @if ($required)
            <span class="text-rose-600" aria-hidden="true">*</span>
            <span class="sr-only">{{ __('Required') }}</span>
        @endif
    </label>
    {{ $slot }}
    @if ($hint)
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
    <x-input-error :messages="$errors->get($errorKey ?? $id)" class="mt-1" role="alert" />
</div>
