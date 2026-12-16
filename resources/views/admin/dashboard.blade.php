<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.dashboard'))

@section('admin-content')
    @can('admin')
        @include('version.version-banner')
    @endcan

    <div class="admin-page-heading">
        <div>
            <p class="admin-eyebrow">{{ config('app.name', 'yvsou-cms') }}</p>
            <h1 class="admin-page-title">{{ __('dashboard.dashboard') }}</h1>
            <p class="admin-page-description">{{ __('Manage your workspace and site settings.') }}</p>
        </div>
    </div>

    <section class="admin-card-grid" aria-label="{{ __('Quick access') }}">
        <a href="{{ route('domainview.index', ['groupid' => '0']) }}" class="admin-feature-card">
            <span class="admin-feature-icon" aria-hidden="true">▦</span>
            <span class="admin-feature-title">{{ __('header.rootdomaintool') }}</span>
            <span class="admin-feature-description">{{ __('Browse domains, manage content, and open domain tools.') }}</span>
            <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
        </a>

        <a href="{{ route('admin.profile.edit') }}" class="admin-feature-card">
            <span class="admin-feature-icon" aria-hidden="true">♙</span>
            <span class="admin-feature-title">{{ __('profile.title') }}</span>
            <span class="admin-feature-description">{{ __('View and update your account profile.') }}</span>
            <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
        </a>

        @can('admin')
            <a href="{{ route('admin.usercenter.index') }}" class="admin-feature-card">
                <span class="admin-feature-icon" aria-hidden="true">♧</span>
                <span class="admin-feature-title">{{ __('dashboard.usercenter') }}</span>
                <span class="admin-feature-description">{{ __('Manage user accounts and access.') }}</span>
                <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
            </a>
            <a href="{{ route('admin.plugins.index') }}" class="admin-feature-card">
                <span class="admin-feature-icon" aria-hidden="true">◇</span>
                <span class="admin-feature-title">{{ __('dashboard.plugins') }}</span>
                <span class="admin-feature-description">{{ __('Review and manage installed plugins.') }}</span>
                <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
            </a>
            <a href="{{ route('admin.setmail.edit') }}" class="admin-feature-card">
                <span class="admin-feature-icon" aria-hidden="true">✉</span>
                <span class="admin-feature-title">{{ __('dashboard.mailsettings') }}</span>
                <span class="admin-feature-description">{{ __('Configure outgoing mail settings.') }}</span>
                <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
            </a>
            <a href="{{ route('admin.setcustomconfig.edit') }}" class="admin-feature-card">
                <span class="admin-feature-icon" aria-hidden="true">⚙</span>
                <span class="admin-feature-title">{{ __('dashboard.custompagesettings') }}</span>
                <span class="admin-feature-description">{{ __('Configure custom pages and site options.') }}</span>
                <span class="admin-feature-action">{{ __('Open') }} <span aria-hidden="true">→</span></span>
            </a>
        @endcan
    </section>
@endsection
