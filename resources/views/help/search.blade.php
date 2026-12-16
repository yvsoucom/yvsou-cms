<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page class="mx-auto max-w-4xl space-y-5">
        <header class="space-y-1">
            <h1 class="ui-title">Help search</h1>
            <p class="ui-description">Search the help documents.</p>
        </header>

        <x-ui.panel>
            <form method="GET" action="{{ route('help.search') }}" class="flex flex-col gap-3 sm:flex-row">
                <label for="help-query" class="sr-only">Search help documents</label>
                <input id="help-query" name="q" type="search" value="{{ $query }}"
                    maxlength="100" required
                    class="ui-form-control min-w-0 flex-1"
                    placeholder="Search help documents">
                <button type="submit" class="ui-button ui-button-primary shrink-0">Search</button>
            </form>
        </x-ui.panel>

        <p class="ui-description" role="status">Found {{ count($results) }} matching documents.</p>

        @forelse ($results as $result)
            <x-ui.panel>
                <article>
                    <h2 class="ui-panel-title">{{ $result['title'] }}</h2>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $result['snippet'] }}</p>
                </article>
            </x-ui.panel>
        @empty
            <x-ui.panel>
                <p>No matching help documents were found.</p>
            </x-ui.panel>
        @endforelse
    </x-ui.page>
@endsection
