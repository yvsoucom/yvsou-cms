<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.base')

@section('body-class', 'bg-[#FDFDFC] dark:bg-[#0a0a0a] text-[#1b1b18] p-6 lg:p-8 min-h-screen')

@section('body-content')
    @include('components.header')
    <div class="mt-8"></div>

    <div class="min-h-[200px] bg-white p-4 text-black dark:bg-gray-800 dark:text-white">
        @if (config('yvsou_config.BLOCKBOT'))
            @if (session('human_verified') || Auth::check())
                @yield('content')
            @else
                <div class="text-center text-gray-500 dark:text-gray-400">
                    <p>Please complete human verification above to view content.</p>
                </div>
            @endif
        @else
            @yield('content')
        @endif
    </div>

    <div class="mt-8"></div>
    @include('components.footer')
@endsection
