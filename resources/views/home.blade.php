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

{{-- resources/views/home.blade.php --}}

@extends('layouts.app')
 
@section('content')
    <div class="domain-home min-h-[calc(100dvh-4rem)] px-3 py-5 text-slate-900 dark:text-slate-100 sm:px-6 lg:px-8">
        <div class="mx-auto grid max-w-7xl grid-cols-1 items-start gap-5 xl:grid-cols-12">
            <aside class="space-y-5 xl:sticky xl:top-20 xl:col-span-5">
                <section class="domain-home-card">
                    <div class="domain-home-section-heading">
                        <div>
                            <p class="domain-home-eyebrow">{{ __('search.keywordsearch') }}</p>
                            <h1 class="domain-home-title">{{ __('search.directorysearch') }}</h1>
                        </div>
                    </div>
                    @include('search.search')
                </section>

                <section class="domain-home-card">
                    <div class="domain-home-section-heading">
                        <div>
                            <p class="domain-home-eyebrow">{{ __('domain.domaintree') }}</p>
                            <h2 class="domain-home-title">{{ __('domain.domaintree') }}</h2>
                        </div>
                    </div>
                    @livewire('show-domain-tree')
                </section>
            </aside>

            <main class="space-y-5 xl:col-span-7" aria-label="{{ __('headline.newposts') }}">
                <section class="domain-home-card">
                    @include('newpage')
                </section>
                <section class="domain-home-card">
                    @include('newdir')
                </section>
            </main>
        </div>
    </div>
 
@endsection