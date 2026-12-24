<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('dashboard.plugins'))

@section('admin-content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('plugin.Plugin Manager')"
            :description="__('Plugins run as independent applications and are deployed outside Core.')"
        />
        <x-ui.panel class="max-w-3xl">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">Independent plugin applications</h2>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                Core does not install, register, identify, start, stop, monitor, or update plugin applications.
                Each plugin owns its frontend, REST API, runtime, configuration, data, authentication integration,
                deployment, health checks, logs, and recovery.
            </p>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                Open a plugin through its own deployment URL. Its frontend communicates directly with its REST API.
                Core provides user authentication and permission APIs; plugin-specific failures remain within that plugin.
            </p>
        </x-ui.panel>
    </x-ui.page>
@endsection
