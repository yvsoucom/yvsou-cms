<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.base')

@section('body-class', 'bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100 min-h-screen')

@section('body-content')
    <div class="admin-shell">
        <a class="admin-skip-link" href="#admin-main">{{ __('Skip to main content') }}</a>
        <aside class="admin-sidebar" aria-label="{{ __('dashboard.dashboard') }}">
            <div class="admin-sidebar-heading">
                <span class="admin-sidebar-eyebrow">{{ config('app.name', 'yvsou-cms') }}</span>
                <h2>{{ __('dashboard.dashboard') }}</h2>
            </div>

            <nav class="admin-nav">
                <a href="{{ route('dashboard') }}"
                   @class(['admin-nav-link', 'is-active' => request()->routeIs('dashboard')])
                   @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                    <span class="admin-nav-icon" aria-hidden="true">⌂</span>
                    <span>{{ __('dashboard.dashboard') }}</span>
                </a>

                <a href="{{ route('admin.profile.edit') }}"
                   @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.profile.*')])
                   @if(request()->routeIs('admin.profile.*')) aria-current="page" @endif>
                    <span class="admin-nav-icon" aria-hidden="true">♙</span>
                    <span>{{ __('profile.title') }}</span>
                </a>

                @can('admin')
                    <div class="admin-nav-section">{{ __('Administration') }}</div>
                    <a href="{{ route('admin.usercenter.index') }}"
                       @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.usercenter.*')])
                       @if(request()->routeIs('admin.usercenter.*')) aria-current="page" @endif>
                        <span class="admin-nav-icon" aria-hidden="true">♙</span>
                        <span>{{ __('dashboard.usercenter') }}</span>
                    </a>
                    <a href="{{ route('admin.plugins.index') }}"
                       @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.plugins.*')])
                       @if(request()->routeIs('admin.plugins.*')) aria-current="page" @endif>
                        <span class="admin-nav-icon" aria-hidden="true">◇</span>
                        <span>{{ __('dashboard.plugins') }}</span>
                    </a>
                    <a href="{{ route('admin.setmail.edit') }}"
                       @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.setmail.*')])
                       @if(request()->routeIs('admin.setmail.*')) aria-current="page" @endif>
                        <span class="admin-nav-icon" aria-hidden="true">✉</span>
                        <span>{{ __('dashboard.mailsettings') }}</span>
                    </a>
                    <a href="{{ route('admin.setcustomconfig.edit') }}"
                       @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.setcustomconfig.*')])
                       @if(request()->routeIs('admin.setcustomconfig.*')) aria-current="page" @endif>
                        <span class="admin-nav-icon" aria-hidden="true">⚙</span>
                        <span>{{ __('dashboard.custompagesettings') }}</span>
                    </a>
                    <a href="{{ route('admin.castmsg.edit') }}"
                       @class(['admin-nav-link', 'is-active' => request()->routeIs('admin.castmsg.*')])
                       @if(request()->routeIs('admin.castmsg.*')) aria-current="page" @endif>
                        <span class="admin-nav-icon" aria-hidden="true">▤</span>
                        <span>{{ __('dashboard.castmsg') }}</span>
                    </a>
                @endcan

                <div class="admin-nav-divider"></div>
                <a href="{{ route('domainview.index', ['groupid' => '0']) }}" @class(['admin-nav-link', 'is-active' => request()->routeIs('domainview.*')]) @if(request()->routeIs('domainview.*')) aria-current="page" @endif>
                    <span class="admin-nav-icon" aria-hidden="true">▦</span>
                    <span>{{ __('header.rootdomaintool') }}</span>
                </a>
            </nav>

            <div class="admin-sidebar-footer">
                <span class="admin-user-name">{{ Auth::user()->name }}</span>
                <span class="admin-user-email">{{ Auth::user()->email }}</span>
            </div>
        </aside>

        <div class="admin-workspace">
            <header class="admin-topbar">
                <div>
                    <p class="admin-topbar-label">{{ config('app.name', 'yvsou-cms') }}</p>
                    <p class="admin-topbar-context">@yield('admin-breadcrumb', __('dashboard.dashboard'))</p>
                </div>
                <nav class="admin-topbar-actions" aria-label="{{ __('Account navigation') }}">
                    <a href="{{ route('home') }}" class="admin-text-link">{{ __('Home') }}</a>
                    <a href="{{ route('admin.profile.edit') }}" class="admin-text-link">{{ __('profile.title') }}</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="admin-text-button">{{ __('auth.logout') }}</button>
                    </form>
                </nav>
            </header>

            <main id="admin-main" class="admin-main" tabindex="-1">
                @yield('admin-content')
            </main>
        </div>
    </div>
@endsection
