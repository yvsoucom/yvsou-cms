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
                <h1 class="domain-title">{{ __('domain.createdomaintitledescription') }}</h1>
                <p class="domain-description">{{ __('Create a child domain and provide its title in the available languages.') }}</p>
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

        <form method="POST" action="{{ route('domainview.storesub') }}" class="domain-form-card">
            @csrf
            <input type="hidden" name="groupid" value="{{ $groupid }}">

            <div class="domain-form-grid">
                @foreach ($getlangSet as $code => $language)
                    <fieldset class="domain-form-field">
                        <legend class="domain-form-language">{{ $language }}</legend>

                        <label for="title-{{ $code }}" class="domain-form-label">
                            {{ __('domain.domaintitle') }}
                            @if ($code === app()->getLocale())
                                <span class="domain-form-required">*</span>
                            @endif
                        </label>
                        <input type="text" id="title-{{ $code }}" name="titles[{{ $code }}]"
                            value="{{ old('titles.' . $code) }}" placeholder="{{ __('Title in :language', ['language' => $language]) }}"
                            @if ($code === app()->getLocale()) required @endif
                            class="domain-form-input">
                        @error('titles.' . $code)
                            <p class="domain-form-error">{{ $message }}</p>
                        @enderror

                        <label for="desc-{{ $code }}" class="domain-form-label">
                            {{ __('domain.domaindescription') }}
                        </label>
                        <textarea id="desc-{{ $code }}" name="descriptions[{{ $code }}]" rows="4"
                            placeholder="{{ __('Description in :language', ['language' => $language]) }}"
                            class="domain-form-input">{{ old('descriptions.' . $code) }}</textarea>
                        @error('descriptions.' . $code)
                            <p class="domain-form-error">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endforeach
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
