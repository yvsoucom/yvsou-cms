<?php
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')
@section('admin-breadcrumb', __('dashboard.plugins'))
@section('admin-content')
<x-ui.page>
    <x-admin.page-heading :title="__('plugin.Plugin Manager')" :description="'Independent plugin REST integration and optional source inspection.'" />
    <x-ui.panel class="max-w-3xl">
        <h2 class="text-base font-semibold text-slate-900 dark:text-white">Independent plugin services</h2>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
            Core routes configured plugin REST services, checks their health, and can render remote shortcodes.
            It does not register instances, install plugins, execute plugin PHP, or manage plugin processes.
        </p>
        <h3 class="mt-6 text-base font-semibold">Optional ZIP source scan</h3>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">The archive is inspected in place. Core does not extract, install, or execute its contents. Static checks are heuristic and are not a security certification.</p>
        <form class="mt-4 space-y-3" method="POST" action="{{ route('admin.plugins.scan') }}" enctype="multipart/form-data">
            @csrf
            <input type="file" name="plugin_zip" accept=".zip,application/zip" required class="block w-full text-sm">
            @error('plugin_zip') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">Scan ZIP</button>
        </form>
        @if(session('plugin_scan_result'))
            @php($scan = session('plugin_scan_result'))
            <div class="mt-5 rounded border p-3 text-sm">
                <p><strong>{{ $scan['plugin'] }} {{ $scan['version'] }}</strong> · {{ $scan['files'] }} files</p>
                <p class="break-all">SHA-256: {{ $scan['sha256'] }}</p>
                <p>{{ count($scan['findings']) }} review finding(s)</p>
                @foreach($scan['findings'] as $finding)
                    <p class="mt-1 text-amber-700">{{ $finding['severity'] }}: {{ $finding['file'] }} — {{ $finding['rule'] }}</p>
                @endforeach
                <p class="mt-2 text-slate-500">{{ $scan['note'] }}</p>
            </div>
        @endif
    </x-ui.panel>
</x-ui.page>
@endsection
