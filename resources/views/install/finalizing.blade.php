<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('installer.finalizing_title') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; font: 16px/1.6 system-ui, sans-serif; background: #f4f6f9; color: #182230; }
        main { width: min(100%, 34rem); box-sizing: border-box; padding: 2rem; border: 1px solid #d8dee8; border-radius: 1rem; background: #fff; box-shadow: 0 1rem 3rem #18223012; }
        h1 { margin-top: 0; font-size: 1.6rem; }
        p { color: #526071; }
        button { min-height: 2.8rem; padding: .65rem 1.1rem; border: 0; border-radius: .55rem; background: #2457c5; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        button:focus-visible { outline: 3px solid #8bb5ff; outline-offset: 3px; }
        @media (prefers-color-scheme: dark) {
            body { background: #111827; color: #eef2f7; }
            main { background: #1f2937; border-color: #374151; }
            p { color: #c2cad5; }
        }
    </style>
</head>
<body>
<main>
    <h1>{{ __('installer.finalizing_title') }}</h1>
    <p>{{ __('installer.finalizing_description') }}</p>
    <form method="POST" action="{{ route('install.finalize') }}">
        @csrf
        <button type="submit">{{ __('installer.finalize_button') }}</button>
    </form>
</main>
</body>
</html>
