<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <main class="mx-auto mt-12 max-w-lg rounded-lg bg-white p-6 shadow dark:bg-gray-800">
        <h1 class="mb-4 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Human verification') }}</h1>
        <p class="mb-4 text-gray-700 dark:text-gray-300">{{ __('Enter the characters shown in the image and confirm the verification checkbox.') }}</p>

        @if (session('success'))
            <p class="mb-4 text-green-700" role="status">{{ session('success') }}</p>
        @endif

        <form method="POST" action="{{ route('verify') }}" class="space-y-4">
            @csrf
            <div>
                <div class="mb-2 flex items-center gap-3">
                    <img id="verification-captcha-image" src="{{ captcha_src() }}" alt="{{ __('CAPTCHA challenge') }}">
                    <button type="button" onclick="refreshVerificationCaptcha()" class="text-sm text-blue-600">{{ __('Reload') }}</button>
                </div>
                <label for="captcha" class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('CAPTCHA') }}</label>
                <input id="captcha" name="captcha" type="text" required autocomplete="off"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('captcha')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input name="drag_verified" type="checkbox" value="1" required>
                    {{ __('I confirm that I am human') }}
                </label>
                @error('drag_verified')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700">
                {{ __('Verify') }}
            </button>
        </form>
    </main>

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
