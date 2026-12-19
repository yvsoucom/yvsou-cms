<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */
?>

{{-- resources/views/home.blade.php --}}

@extends('layouts.app')

@section('content')
    <x-ui.page class="domain-home min-h-[calc(100dvh-4rem)] px-3 py-5 text-slate-900 dark:text-slate-100 sm:px-6 lg:px-8">
        <div class="mx-auto grid max-w-7xl grid-cols-1 items-start gap-5 xl:grid-cols-12">
            <aside class="space-y-5 xl:sticky xl:top-20 xl:col-span-5">
                <x-ui.panel class="domain-home-card">
                    <x-slot:heading>
                        <div>
                            <p class="ui-eyebrow">{{ __('search.keywordsearch') }}</p>
                            <h1 class="ui-panel-title">{{ __('search.directorysearch') }}</h1>
                        </div>
                    </x-slot:heading>
                    @include('search.search')
                </x-ui.panel>

                <x-ui.panel class="domain-home-card">
                    <x-slot:heading>
                        <div>
                            <p class="ui-eyebrow">{{ __('domain.domaintree') }}</p>
                            <h2 class="ui-panel-title">{{ __('domain.domaintree') }}</h2>
                        </div>
                    </x-slot:heading>
                    @livewire('show-domain-tree')
                </x-ui.panel>
            </aside>

            <main class="space-y-5 xl:col-span-7" aria-label="{{ __('headline.newposts') }}">
                <x-ui.panel class="domain-home-card">
                    @include('newpage')
                </x-ui.panel>
                <x-ui.panel class="domain-home-card">
                    @include('newdir')
                </x-ui.panel>
            </main>
        </div>
    </x-ui.page>
@endsection