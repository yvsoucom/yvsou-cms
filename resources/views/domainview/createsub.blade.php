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

        <x-form-error-summary />

        <form method="POST" action="{{ route('domainview.storesub') }}" class="domain-form-card">
            @csrf
            <input type="hidden" name="groupid" value="{{ $groupid }}">

            <div class="domain-form-grid">
                @foreach ($getlangSet as $code => $language)
                    <fieldset class="domain-form-field">
                        <legend class="domain-form-language">{{ $language }}</legend>

                        <x-form-field
                            :id="'title-' . $code"
                            :label="__('domain.domaintitle')"
                            :error-key="'titles.' . $code"
                            :required="$code === app()->getLocale()"
                        >
                            <x-text-input
                                :id="'title-' . $code"
                                type="text"
                                :name="'titles[' . $code . ']'"
                                :value="old('titles.' . $code)"
                                :placeholder="__('Title in :language', ['language' => $language])"
                                :required="$code === app()->getLocale()"
                                class="domain-form-input"
                            />
                        </x-form-field>

                        <x-form-field
                            :id="'desc-' . $code"
                            :label="__('domain.domaindescription')"
                            :error-key="'descriptions.' . $code"
                        >
                            <textarea
                                id="desc-{{ $code }}"
                                name="descriptions[{{ $code }}]"
                                rows="4"
                                placeholder="{{ __('Description in :language', ['language' => $language]) }}"
                                class="domain-form-input"
                            >{{ old('descriptions.' . $code) }}</textarea>
                        </x-form-field>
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
