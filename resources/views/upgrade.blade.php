<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page class="mx-auto max-w-3xl">
        <x-ui.panel>
            <div class="flex items-start gap-4">
                <div class="rounded-full bg-amber-100 p-3 text-amber-700 dark:bg-amber-950 dark:text-amber-300" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3h.008M10.29 3.86 1.82 18.5A1.5 1.5 0 0 0 3.12 20.75h17.76a1.5 1.5 0 0 0 1.3-2.25L13.71 3.86a1.98 1.98 0 0 0-3.42 0Z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="ui-title">Upgrade required</h1>
                    <p class="mt-2 leading-7 text-gray-600 dark:text-gray-300">A newer version is required. Please contact yvsoucom@gmail.com to arrange the upgrade.</p>
                </div>
            </div>
        </x-ui.panel>
    </x-ui.page>
@endsection
