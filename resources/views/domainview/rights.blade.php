<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <main class="domain-workspace">
        <header class="domain-form-header">
            <div>
                <p class="domain-eyebrow">{{ __('Domain workspace') }}</p>
                <h1 class="domain-title">{{ __('right.editdomainright') }}</h1>
                <p class="domain-description">{{ __('Configure the rights available to each role in this domain.') }} {{ __('Directory read/write, child creation, and directory visibility are separate permissions.') }}</p>
                <div class="domain-id-row">
                    <span>{{ __('Domain ID') }}</span>
                    <code>{{ $groupid }}</code>
                </div>
            </div>
            <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                ← {{ __('Back to domain') }}
            </a>
        </header>

        @if (session('success'))
            <div role="status" class="domain-alert domain-alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="domain-alert domain-alert-error">
                <p class="font-semibold">{{ __('Please correct the following errors:') }}</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="domain-card" aria-label="{{ __('Domain role permissions') }}">
            <div class="domain-table-scroll">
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
                            @endphp
                            <tr>
                                <th scope="row">{{ __('right.' . $role['label']) }}</th>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.writedir') }} — {{ __('right.' . $role['label']) }}">
                                        <label><input form="{{ $formId }}" type="radio" name="write" value="1" {{ ($value >> 3) & 1 ? 'checked' : '' }}> Yes</label>
                                        <label><input form="{{ $formId }}" type="radio" name="write" value="0" {{ ((($value >> 3) & 1) == 0) ? 'checked' : '' }}> No</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.readdir') }} — {{ __('right.' . $role['label']) }}">
                                        <label><input form="{{ $formId }}" type="radio" name="read" value="1" {{ ($value >> 2) & 1 ? 'checked' : '' }}> Yes</label>
                                        <label><input form="{{ $formId }}" type="radio" name="read" value="0" {{ ((($value >> 2) & 1) == 0) ? 'checked' : '' }}> No</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.adddir') }} — {{ __('right.' . $role['label']) }}">
                                        <label><input form="{{ $formId }}" type="radio" name="addchild" value="1" {{ ($value >> 1) & 1 ? 'checked' : '' }}> Yes</label>
                                        <label><input form="{{ $formId }}" type="radio" name="addchild" value="0" {{ ((($value >> 1) & 1) == 0) ? 'checked' : '' }}> No</label>
                                    </div>
                                </td>
                                <td>
                                    <div class="domain-rights-choice" aria-label="{{ __('right.showdir') }} — {{ __('right.' . $role['label']) }}">
                                        <label><input form="{{ $formId }}" type="radio" name="showdir" value="1" {{ ($value >> 0) & 1 ? 'checked' : '' }}> Yes</label>
                                        <label><input form="{{ $formId }}" type="radio" name="showdir" value="0" {{ ((($value >> 0) & 1) == 0) ? 'checked' : '' }}> No</label>
                                    </div>
                                </td>
                                <td>
                                    <form id="{{ $formId }}" method="POST" action="{{ route('domainview.rights.update', $groupid) }}">
                                        @csrf
                                        <input type="hidden" name="groupid" value="{{ $groupid }}">
                                        <input type="hidden" name="role_key" value="{{ $role['key'] }}">
                                        <button type="submit" aria-label="{{ __('Save permissions for :role', ['role' => __('right.' . $role['label'])]) }}" class="domain-button domain-button-primary domain-rights-save">
                                            {{ __('right.save') }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </main>
@endsection
