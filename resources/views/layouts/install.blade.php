{{-- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. --}}
{{-- SPDX-FileContributor: Lican Huang --}}
{{-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('installer.title') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.4.1/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="min-h-screen bg-gray-100 px-4 py-8 text-gray-900">
    <main class="mx-auto w-full max-w-4xl">
        @if (session('message'))
            <div class="mb-4 rounded bg-green-100 p-3 text-green-800">{{ session('message') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded bg-red-100 p-3 text-red-800">
                <ul class="list-disc pl-5">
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
