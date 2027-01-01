<?php
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')
@section('admin-breadcrumb', __('dashboard.plugins'))
@section('admin-content')
<x-ui.page>
    <x-admin.page-heading :title="__('plugin.Plugin Manager')" :description="'Independent plugin services are separately managed applications. Review their identities and control their access to Core APIs; Core never manages plugin process lifecycles.'" />
    @if(session('status')) <div role="status" class="mb-4 rounded border border-green-300 bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</div> @endif
    @if($errors->has('registration')) <div role="alert" class="mb-4 rounded border border-red-300 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first('registration') }}</div> @endif
    <x-ui.panel class="mb-6">
        <h2 class="text-base font-semibold">Plugin registration requests</h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Approve Registration recognizes the cryptographic identity only. Enable Plugin separately grants Core API access. Disable and Revoke never stop or signal a plugin process.</p>
        @php($pending = array_filter($registrations, fn($item) => ($item['status'] ?? null) === 'pending'))
        <p class="mt-3 text-sm font-medium">Pending requests: {{ count($pending) }}</p>
        @forelse($registrations as $registration)
            <article class="mt-4 rounded border border-slate-200 p-4 dark:border-slate-700">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-semibold">{{ $registration['display_name'] ?: 'Unnamed plugin' }} <span class="ml-2 rounded bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">{{ $registration['status'] }}</span></h3>
                        <p class="mt-1 text-xs text-slate-500">Registration ID: <code>{{ $registration['id'] }}</code></p>
                        <p class="text-xs text-slate-500">Key fingerprint: <code>{{ $registration['key_id'] }}</code> · {{ $registration['deployment_type'] }}</p>
                        <p class="mt-2 text-sm">{{ $registration['description'] }}</p>
                        <p class="text-xs text-slate-500">Version: {{ $registration['version'] ?: 'Not supplied' }} · Operator: {{ $registration['operator'] ?: 'Not supplied' }}</p>
                        <p class="mt-2 text-sm">Requested scopes: {{ implode(', ', $registration['requested_scopes'] ?? []) ?: 'None' }}</p>
                        @if(!empty($registration['runtime_metadata'])) <p class="mt-1 break-all text-xs text-slate-500">Runtime metadata: {{ json_encode($registration['runtime_metadata']) }}</p> @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if($registration['status']==='pending' || !empty($registration['pending_scope_approval']))
                            <form method="POST" action="{{ route('admin.plugins.approve',$registration['id']) }}" class="flex flex-wrap items-center gap-2">@csrf
                                @foreach(($registration['status']==='pending' ? ($registration['requested_scopes'] ?? []) : ($registration['pending_scope_approval'] ?? [])) as $requestedScope)
                                    <label class="flex items-center gap-1 text-xs"><input name="scopes[]" value="{{ $requestedScope }}" type="checkbox" checked> {{ $requestedScope }}</label>
                                @endforeach
                                <button class="rounded bg-blue-700 px-3 py-2 text-sm text-white" type="submit">{{ $registration['status']==='pending' ? 'Approve Registration' : 'Approve Scope Changes' }}</button>
                            </form>
                        @elseif(in_array($registration['status'],['registered','disabled'],true))
                            <form method="POST" action="{{ route('admin.plugins.enable',$registration['id']) }}">@csrf<button class="rounded bg-green-700 px-3 py-2 text-sm text-white" type="submit">Enable Plugin</button></form>
                        @elseif($registration['status']==='enabled')
                            <form method="POST" action="{{ route('admin.plugins.disable',$registration['id']) }}">@csrf<button class="rounded bg-amber-600 px-3 py-2 text-sm text-white" type="submit">Disable Plugin</button></form>
                        @endif
                        @if(!in_array($registration['status'],['pending','revoked'],true))
                            <form method="POST" action="{{ route('admin.plugins.revoke',$registration['id']) }}" onsubmit="return confirm('Permanently revoke this plugin identity?')">@csrf<button class="rounded border border-red-500 px-3 py-2 text-sm text-red-700" type="submit">Revoke</button></form>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <p class="mt-4 text-sm text-slate-500">No plugin registration requests.</p>
        @endforelse
    </x-ui.panel>
    <x-ui.panel class="max-w-3xl">
        <h2 class="text-base font-semibold">Optional ZIP source scan</h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">The archive is inspected in place. Core does not extract, install, or execute its contents. Static checks are heuristic and are not a security certification.</p>
        <form class="mt-4 space-y-3" method="POST" action="{{ route('admin.plugins.scan') }}" enctype="multipart/form-data">@csrf
            <input type="file" name="plugin_zip" accept=".zip,application/zip" required class="block w-full text-sm">
            @error('plugin_zip') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">Scan ZIP</button>
        </form>
        @if(session('plugin_scan_result'))
            @php($scan=session('plugin_scan_result'))
            <div class="mt-5 rounded border p-3 text-sm"><p><strong>{{ $scan['plugin'] }} {{ $scan['version'] }}</strong> · {{ $scan['files'] }} files</p><p class="break-all">SHA-256: {{ $scan['sha256'] }}</p><p>{{ count($scan['findings']) }} review finding(s)</p>@foreach($scan['findings'] as $finding)<p class="mt-1 text-amber-700">{{ $finding['severity'] }}: {{ $finding['file'] }} — {{ $finding['rule'] }}</p>@endforeach<p class="mt-2 text-slate-500">{{ $scan['note'] }}</p></div>
        @endif
    </x-ui.panel>
</x-ui.page>
@endsection
