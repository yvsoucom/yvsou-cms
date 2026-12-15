<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <h1 class="text-xl font-semibold">Help search</h1>

        <form method="GET" action="{{ route('help.search') }}" class="flex gap-2">
            <label for="help-query" class="sr-only">Search help documents</label>
            <input id="help-query" name="q" type="search" value="{{ $query }}"
                maxlength="100" required
                class="min-w-0 flex-1 rounded border border-gray-300 px-3 py-2 text-gray-900"
                placeholder="Search help documents">
            <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-white">Search</button>
        </form>

        <p>Found {{ count($results) }} matching documents.</p>

        @forelse ($results as $result)
            <article class="rounded border border-gray-200 p-4">
                <h2 class="font-semibold">{{ $result['title'] }}</h2>
                <p class="mt-2 text-sm text-gray-600">{{ $result['snippet'] }}</p>
            </article>
        @empty
            <p>No matching help documents were found.</p>
        @endforelse
    </div>
@endsection
