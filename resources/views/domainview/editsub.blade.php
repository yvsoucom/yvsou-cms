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
                <h1 class="domain-title">{{ __('domain.updatedomaintitledescription') }}</h1>
                <p class="domain-description">{{ __('Update the title and description for the selected language.') }}</p>
                <div class="domain-id-row">
                    <span>{{ __('Domain ID') }}</span>
                    <code>{{ $groupid }}</code>
                </div>
            </div>
            <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                <span aria-hidden="true">←</span>{{ __('Back to domain') }}
            </a>
        </header>

        <x-form-error-summary />

        <form method="POST" action="{{ route('domainview.updatedomain') }}" class="domain-form-card">
            @csrf
            <input type="hidden" name="groupid" value="{{ $groupid }}">
            <input type="hidden" name="id" value="{{ $domainproperty->first()->id }}">
            <input type="hidden" name="lang" value="{{ $domainproperty->first()->lang }}">

            <div class="domain-form-grid">
                <x-form-field
                    id="title"
                    :label="__('domain.domaintitle')"
                    error-key="title"
                    :required="true"
                >
                    <x-text-input
                        id="title"
                        type="text"
                        name="title"
                        :value="old('title', $domainproperty->first()->domain_dict_name ?? '')"
                        required
                        class="domain-form-input"
                    />
                </x-form-field>

                <x-form-field
                    id="description"
                    :label="__('domain.domaindescription')"
                    error-key="description"
                >
                    <textarea
                        id="description"
                        name="description"
                        rows="5"
                        class="domain-form-input"
                    >{{ old('description', $domainproperty->first()->description ?? '') }}</textarea>
                </x-form-field>
            </div>

            <div class="domain-form-footer">
                <a href="{{ route('domainview.index', ['groupid' => $groupid]) }}" class="domain-button domain-button-secondary">
                    {{ __('Cancel') }}
                </a>
                <x-primary-button>{{ __('domain.submit') }}</x-primary-button>
            </div>
        </form>
    </main>
@endsection
