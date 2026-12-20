<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.usercenter'))

@section('admin-content')
    <x-ui.page>
    <x-admin.page-heading
        :title="__('dashboard.usercenter')"
        :description="__('Manage user accounts and access to administration tools.')"
    />

    <x-ui.panel>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('No isolated plugin applications are currently available.') }}</p>
    </x-ui.panel>
    </x-ui.page>
@endsection
