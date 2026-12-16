<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.usercenter'))

@section('admin-content')
    <div class="admin-page-heading">
        <div>
            <h1 class="admin-page-title">{{ __('dashboard.usercenter') }}</h1>
            <p class="admin-page-description">{{ __('Manage user accounts and access to administration tools.') }}</p>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        <ul class="space-y-3">
            @forelse (get_all_plugins() as $plugin)
                @if (!empty($plugin['menus']))
                    @php
                        $menu = $plugin['menus'];
                        $icon = $menu['icon'] ?? '🧩';
                        $name = __($plugin['slug'] . '::menu.' . $menu['name']);
                        $routeName = 'plugins.' . $plugin['slug'] . '.index';
                    @endphp
                    <li class="flex items-center gap-3 rounded-lg border border-slate-100 p-3 text-sm dark:border-slate-800">
                        <span class="text-xl" aria-hidden="true">{{ $icon }}</span>
                        <a href="{{ route($routeName) }}" class="font-semibold text-slate-800 no-underline hover:text-blue-700 dark:text-slate-100 dark:hover:text-blue-300">
                            {{ $name }}
                        </a>
                    </li>
                @endif
            @empty
                <li class="rounded-lg bg-slate-50 p-4 text-sm text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    {{ __('No administration tools are currently available.') }}
                </li>
            @endforelse
        </ul>
    </div>
@endsection
