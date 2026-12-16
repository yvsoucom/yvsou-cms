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
                <h1 class="domain-title">{{ __('domain.updatedomaintitledescription') }}</h1>
                <p class="domain-description">{{ __('Update the title and description for the selected language.') }}</p>
                <div class="domain-id-row">
                    <span>{{ __('Domain ID') }}</span>
                    <code>{{ $groupid }}</code>
                </div>
            </div>
            <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                ← {{ __('Back to domain') }}
            </a>
        </header>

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

        <form method="POST" action="{{ route('domainview.updatedomain') }}" class="domain-form-card">
            @csrf
            <input type="hidden" name="groupid" value="{{ $groupid }}">
            <input type="hidden" name="id" value="{{ $domainproperty->first()->id }}">
            <input type="hidden" name="lang" value="{{ $domainproperty->first()->lang }}">

            <div class="domain-form-grid">
                <div class="domain-form-field">
                    <label for="title" class="domain-form-label">{{ __('domain.domaintitle') }}</label>
                    <input type="text" id="title" name="title" required
                        value="{{ old('title', $domainproperty->first()->domain_dict_name ?? '') }}"
                        class="domain-form-input">
                    @error('title')
                        <p class="domain-form-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="domain-form-field">
                    <label for="description" class="domain-form-label">{{ __('domain.domaindescription') }}</label>
                    <textarea id="description" name="description" rows="5"
                        class="domain-form-input">{{ old('description', $domainproperty->first()->description ?? '') }}</textarea>
                    @error('description')
                        <p class="domain-form-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="domain-form-footer">
                <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                    {{ __('Cancel') }}
                </a>
                <button type="submit" class="domain-button domain-button-primary">{{ __('domain.submit') }}</button>
            </div>
        </form>
    </main>
@endsection
