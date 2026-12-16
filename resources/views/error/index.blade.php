<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page class="mx-auto max-w-2xl">
        <x-ui.panel>
            <div class="text-center">
                <p class="text-sm font-semibold uppercase tracking-wider text-red-600 dark:text-red-400">Request error</p>
                <h1 class="mt-2 text-2xl font-bold">Something went wrong</h1>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">Error number: <span class="font-mono font-semibold">{{ $errorno }}</span></p>
                <a href="{{ route('home') }}" class="ui-button ui-button-primary mt-6">{{ __('Back to home') }}</a>
            </div>
        </x-ui.panel>
    </x-ui.page>
@endsection
