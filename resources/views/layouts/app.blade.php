<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025  
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */
?>

<!DOCTYPE html>
<!-- #endregion -->

<html lang="{{ str_replace('_', '-', App::getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>yvsou.com</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    <!-- Styles / Scripts -->
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <link href="{{ asset('css/fallback.css') }}" rel="stylesheet">
    @endif

    @stack('styles')

</head>

@php($isAdminArea = request()->routeIs('dashboard', 'admin.*'))

<body class="{{ $isAdminArea ? 'bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 min-h-screen' : 'bg-[#FDFDFC] dark:bg-[#0a0a0a] text-[#1b1b18] p-6 lg:p-8 min-h-screen' }}">

    @if (session('message'))
        <div class="alert alert-success">
            {{ session('message') }}
        </div>
    @endif

    @if(!session('human_verified'))
        @include('components.guest-verification')
    @endif

    @unless ($isAdminArea)\n        @include('components.header')\n    @endunless
    <div class="{{ $isAdminArea ? 'h-3' : 'mt-8' }}"></div>

    <div class="{{ $isAdminArea ? 'min-h-[200px] bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100' : 'min-h-[200px] bg-white text-black dark:bg-gray-800 dark:text-white p-4' }}">
        @if(config('yvsou_config.BLOCKBOT'))
            @if(session('human_verified') || Auth::check())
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


    <div class="{{ $isAdminArea ? 'h-3' : 'mt-8' }}"></div>
    @unless ($isAdminArea)\n        @include('components.footer')\n    @endunless
    <!-- Page-specific scripts -->


    @stack('scripts')
</body>

</html>