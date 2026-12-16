<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props([
    'messages' => null,
    'title' => null,
])

@php
    $summaryMessages = $messages ?? $errors->all();
@endphp

@if (count($summaryMessages) > 0)
    <div {{ $attributes->class(['domain-alert domain-alert-error']) }} role="alert" aria-labelledby="form-error-summary-title">
        <p id="form-error-summary-title" class="font-semibold">
            {{ $title ?? __('Please correct the following errors:') }}
        </p>
        <ul class="mt-2 list-inside list-disc space-y-1">
            @foreach ($summaryMessages as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
