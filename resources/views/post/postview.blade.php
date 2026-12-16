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
            <div class="min-w-0">
                <p class="content-eyebrow">{{ __('postview.postview4domain') }}</p>
                <h1 class="content-page-title">{{ __('postview.postview4domain') }}</h1>
                <p class="content-domain-id">{{ $groupid }}</p>
            </div>
            <div class="content-count-grid">
                <div class="content-count-card">
                    <span>{{ __('postview.postnumbers') }}</span>
                    <strong>{{ $postnumbers }}</strong>
                </div>
                <div class="content-count-card">
                    <span>{{ __('postview.postaLLnumbers') }}</span>
                    <strong>{{ $postallnumbers }}</strong>
                </div>
            </div>
        </header>

        <nav class="content-breadcrumb" aria-label="{{ __('Domain breadcrumb') }}">
            {!! $domain_links !!}
        </nav>

        <x-ui.panel class="content-panel">
            <div class="content-panel-heading">
                <h2>{{ __('postview.postview4domain') }}</h2>
                <form method="POST" action="{{ route('toggle.alist') }}">
                    @csrf
                    <button type="submit" class="content-toggle-button {{ $alist ? 'is-enabled' : '' }}">
                        {{ $alist ? 'ALIST: ON' : 'ALIST: OFF' }}
                    </button>
                </form>
            </div>

            <ul class="content-result-list">
                @forelse ($posts as $item)
                    <li class="content-result-item">
                        <a href="{{ $item['url'] }}" class="content-result-title">{{ $item['title'] }}</a>
                        <span class="content-result-meta">
                            {{ __('by') }} {{ $item['postaliasname'] }} <span aria-hidden="true">·</span> {{ $item['postdate'] }}
                        </span>
                    </li>
                @empty
                    <li class="content-empty-state">{{ __('No posts found in this domain.') }}</li>
                @endforelse
            </ul>
        </x-ui.panel>
    </x-ui.page>
@endsection
