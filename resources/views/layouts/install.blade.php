{{-- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. --}}
{{-- SPDX-FileContributor: Lican Huang --}}
{{-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('installer.title'))</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.4.1/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="min-h-screen bg-slate-100 px-4 py-8 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100 sm:py-12">
    <main class="mx-auto w-full max-w-4xl">
        <header class="mb-6 text-center">
            <p class="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">YVSOU CMS</p>
            <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">{{ __('installer.title') }}</h1>
        </header>

        @if (session('message'))
            <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
                {{ session('message') }}
            </div>
        @endif
        @if (isset($errors) && $errors->any())
            <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200" role="alert">
                <p class="mb-2 font-semibold">{{ __('Please correct the following errors:') }}</p>
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
