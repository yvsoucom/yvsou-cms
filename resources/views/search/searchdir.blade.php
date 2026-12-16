<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025  
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */
?>
@extends('layouts.app')
@section('content')
    <x-ui.page class="content-workspace">
        <header class="content-page-header">
            <div>
                <p class="content-eyebrow">{{ __('Directory search') }}</p>
                <h1 class="content-page-title">Found directories</h1>
                <p class="content-page-subtitle">Browse matching domain directories.</p>
            </div>
            <div class="content-total-badge">
                <strong>{{ count($dirlines) }}</strong>
                <span>Found items</span>
            </div>
        </header>

        <x-ui.panel class="content-panel">
            <ul class="content-result-list">
                @forelse ($dirlines as $item)
                    <li class="content-result-item">
                        <a href="{{ $item['url'] }}" class="content-result-title">
                            <span class="content-result-icon" aria-hidden="true">📁</span>
                            {{ $item['title'] }}
                        </a>
                        <span class="content-result-arrow" aria-hidden="true">→</span>
                    </li>
                @empty
                    <li class="content-empty-state">No matching directories found.</li>
                @endforelse
            </ul>
        </x-ui.panel>
    </x-ui.page>
@endsection
