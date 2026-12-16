<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <main class="domain-workspace">
        <header class="domain-page-header">
            <div class="domain-title-block">
                <p class="domain-eyebrow">{{ __('Domain workspace') }}</p>
                <h1 class="domain-title">{{ __('right.editdomainright') }}</h1>
                <p class="domain-description">
                    {{ __('Configure the rights available to each role in this domain.') }}
                    {{ __('Directory read/write, child creation, and directory visibility are separate permissions.') }}
                </p>
                <div class="domain-id-row">
                    <span>{{ __('Domain ID') }}</span>
                    <code>{{ $groupid }}</code>
                </div>
            </div>
            <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                <span aria-hidden="true">←</span>{{ __('Back to domain') }}
            </a>
        </header>

        @if (session('success'))
            <x-alert type="success">{{ session('success') }}</x-alert>
        @endif
        <x-form-error-summary />

        <section class="domain-card" aria-labelledby="domain-rights-heading">
            <div class="domain-card-heading">
                <div>
                    <h2 id="domain-rights-heading">{{ __('Domain role permissions') }}</h2>
                    <p>{{ __('Choose each permission for a role, then save that role’s settings.') }}</p>
                </div>
            </div>

            <x-responsive-table :label="__('Domain role permissions table')" class="domain-table-scroll">
                <table class="domain-rights-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('right.Role') }}</th>
                            <th scope="col">{{ __('right.writedir') }}</th>
                            <th scope="col">{{ __('right.readdir') }}</th>
                            <th scope="col">{{ __('right.adddir') }}</th>
                            <th scope="col">{{ __('right.showdir') }}</th>
                            <th scope="col">{{ __('right.action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rights as $role)
                            @php
                                $value = $role['value'];
                                $formId = 'domain-rights-' . $loop->index;
                                $roleLabel = __('right.' . $role['label']);
                            @endphp
                            <tr>
                                <th scope="row">{{ $roleLabel }}</th>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.writedir') }} — {{ $roleLabel }}">
                                        <label><input form="{{ $formId }}" type="radio" name="write" value="1" {{ ($value >> 3) & 1 ? 'checked' : '' }}> {{ __('Yes') }}</label>
                                        <label><input form="{{ $formId }}" type="radio" name="write" value="0" {{ ((($value >> 3) & 1) == 0) ? 'checked' : '' }}> {{ __('No') }}</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.readdir') }} — {{ $roleLabel }}">
                                        <label><input form="{{ $formId }}" type="radio" name="read" value="1" {{ ($value >> 2) & 1 ? 'checked' : '' }}> {{ __('Yes') }}</label>
                                        <label><input form="{{ $formId }}" type="radio" name="read" value="0" {{ ((($value >> 2) & 1) == 0) ? 'checked' : '' }}> {{ __('No') }}</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.adddir') }} — {{ $roleLabel }}">
                                        <label><input form="{{ $formId }}" type="radio" name="addchild" value="1" {{ ($value >> 1) & 1 ? 'checked' : '' }}> {{ __('Yes') }}</label>
                                        <label><input form="{{ $formId }}" type="radio" name="addchild" value="0" {{ ((($value >> 1) & 1) == 0) ? 'checked' : '' }}> {{ __('No') }}</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.showdir') }} — {{ $roleLabel }}">
                                        <label><input form="{{ $formId }}" type="radio" name="showdir" value="1" {{ ($value >> 0) & 1 ? 'checked' : '' }}> {{ __('Yes') }}</label>
                                        <label><input form="{{ $formId }}" type="radio" name="showdir" value="0" {{ ((($value >> 0) & 1) == 0) ? 'checked' : '' }}> {{ __('No') }}</label>
                                    </div>
                                </td>
                                <td>
                                    <form id="{{ $formId }}" method="POST" action="{{ route('domainview.rights.update', $groupid) }}">
                                        @csrf
                                        <input type="hidden" name="groupid" value="{{ $groupid }}">
                                        <input type="hidden" name="role_key" value="{{ $role['key'] }}">
                                        <x-primary-button
                                            aria-label="{{ __('Save permissions for :role', ['role' => $roleLabel]) }}"
                                            class="domain-rights-save"
                                        >
                                            {{ __('right.save') }}
                                        </x-primary-button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-responsive-table>
        </section>
    </main>
@endsection
