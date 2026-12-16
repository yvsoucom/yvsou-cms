<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.install')

@section('content')
    <section class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-8">
        <div class="mb-6">
            <p class="text-sm font-medium text-indigo-600 dark:text-indigo-400">Step 2</p>
            <h2 class="mt-1 text-2xl font-bold">WebSocket Server</h2>
        </div>

        <form method="POST" action="{{ route('install.websocket.store') }}">
            @csrf
            <p class="mb-4 leading-7 text-slate-600 dark:text-slate-300">Choose a WebSocket server driver. The service remains disabled by default until you explicitly enable it after deployment.</p>
            <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                Before enabling it, configure a TLS-terminating reverse proxy, keep the server bound to localhost, and issue API tokens with messages.read or messages.write scopes. Anonymous broadcast messaging is not supported.
            </div>

            <div class="mb-7 space-y-3">
                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
                    <input type="radio" name="driver" value="workerman" checked class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                    <span>Workerman (no PHP extension required)</span>
                </label>

                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
                    <input type="radio" name="driver" value="swoole" {{ extension_loaded('swoole') ? '' : 'disabled' }} class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                    <span>Swoole (requires Swoole PHP extension)</span>
                </label>

                @if(!extension_loaded('swoole'))
                    <p class="text-sm text-red-600 dark:text-red-400">Swoole extension not detected. Please install Swoole to enable this option.</p>
                @endif
            </div>

            <div class="flex justify-end border-t border-slate-200 pt-5 dark:border-slate-700">
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">Next</button>
            </div>
        </form>
    </section>
@endsection
