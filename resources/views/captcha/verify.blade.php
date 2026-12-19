<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page class="mx-auto max-w-xl">
        <x-ui.panel>
            <div class="mb-5">
                <h1 class="ui-title">{{ __('Human verification') }}</h1>
                <p class="ui-description mt-2">{{ __('Enter the characters shown in the image and confirm the verification checkbox.') }}</p>
            </div>

            @if (session('success'))
                <p class="ui-alert ui-alert-success mb-5" role="status">{{ session('success') }}</p>
            @endif

            <form method="POST" action="{{ route('verify') }}" class="space-y-5">
                @csrf
                <div>
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        <img id="verification-captcha-image" src="{{ captcha_src() }}" alt="{{ __('CAPTCHA challenge') }}" class="max-w-full rounded border border-gray-200 dark:border-gray-700">
                        <button type="button" onclick="refreshVerificationCaptcha()" class="ui-button ui-button-secondary">{{ __('Reload') }}</button>
                    </div>
                    <label for="captcha" class="ui-form-label">{{ __('CAPTCHA') }}</label>
                    <input id="captcha" name="captcha" type="text" required autocomplete="off" class="ui-form-control mt-1">
                    @error('captcha')
                        <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input name="drag_verified" type="checkbox" value="1" required class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        {{ __('I confirm that I am human') }}
                    </label>
                    @error('drag_verified')
                        <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="ui-button ui-button-primary">{{ __('Verify') }}</button>
                </div>
            </form>
        </x-ui.panel>
    </x-ui.page>

    <script>
        function refreshVerificationCaptcha() {
            const image = document.getElementById('verification-captcha-image');
            if (!image) {
                return;
            }

            const refreshUrl = new URL(image.src, window.location.href);
            refreshUrl.searchParams.set('_refresh', Date.now().toString());
            image.src = refreshUrl.toString();
        }
    </script>
@endsection
