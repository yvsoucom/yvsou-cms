<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
<header class="relative z-40 border-b border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex shrink-0 items-center rounded focus:outline-none focus:ring-2 focus:ring-blue-500" aria-label="{{ config('app.name', 'Home') }}">
                <img class="h-8 w-auto" src="{{ asset('/build/images/app/yvsoulogo.svg') }}" alt="{{ config('app.name', 'YVSOU') }}">
            </a>

            <nav aria-label="{{ __('Primary navigation') }}" class="hidden items-center gap-2 md:flex">
                <div x-data="{ open: false }" class="relative">
                    <button type="button" @click="open = !open" @keydown.escape.window="open = false"
                        :aria-expanded="open.toString()" aria-haspopup="true"
                        class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-950 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                        <span aria-hidden="true">🌐</span><span>{{ __('Language') }}</span>
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 011.06 0L10 10.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.28a.75.75 0 010-1.06z" clip-rule="evenodd"/></svg>
                    </button>
                    <div x-cloak x-show="open" @click.outside="open = false" x-transition
                        class="absolute right-0 mt-2 w-44 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                        @foreach ($getlangSet as $code => $language)
                            <a href="{{ route('lang.setLang', $code) }}" @click="open = false"
                                @class(['block px-4 py-2 text-sm transition hover:bg-slate-50 dark:hover:bg-slate-700', 'font-semibold text-blue-700 dark:text-blue-300' => app()->getLocale() === $code, 'text-slate-700 dark:text-slate-200' => app()->getLocale() !== $code])>
                                {{ $language }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <a href="{{ route('domainview.index', ['groupid' => '0']) }}"
                    @class(['rounded-lg px-3 py-2 text-sm font-medium transition', 'bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300' => request()->routeIs('domainview.*'), 'text-slate-600 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => !request()->routeIs('domainview.*')])
                    @if(request()->routeIs('domainview.*')) aria-current="page" @endif>
                    {{ __('header.rootdomaintool') }}
                </a>

                <div x-data="{ open: false }" class="relative">
                    <button type="button" @click="open = !open" @keydown.escape.window="open = false"
                        :aria-expanded="open.toString()" aria-haspopup="true"
                        class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-950 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                        {{ __('header.help') }}
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 011.06 0L10 10.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.28a.75.75 0 010-1.06z" clip-rule="evenodd"/></svg>
                    </button>
                    <div x-cloak x-show="open" @click.outside="open = false" x-transition
                        class="absolute right-0 mt-2 w-48 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                        <a href="{{ route('help.about') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('help.about') }}</a>
                        <a href="{{ route('help.menu') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('help.menu') }}</a>
                    </div>
                </div>

                @auth
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button type="button" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-950 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                <span>{{ Auth::user()->name }}</span>
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 011.06 0L10 10.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 8.28a.75.75 0 010-1.06z" clip-rule="evenodd"/></svg>
                            </button>
                        </x-slot>
                        <x-slot name="content">
                            <div class="py-1">
                                <a href="{{ route('admin.profile.edit') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('profile.title') }}</a>
                                <a href="{{ route('dashboard') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('dashboard.dashboard') }}</a>
                                <div class="my-1 border-t border-slate-100 dark:border-slate-700"></div>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700">{{ __('auth.logout') }}</button>
                                </form>
                            </div>
                        </x-slot>
                    </x-dropdown>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('auth.login') }}</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('auth.register') }}</a>
                    @endif
                @endauth

                <a href="{{ route('message.index') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('message.message') }}</a>
            </nav>

            <details id="mobile-navigation" class="relative md:hidden">
                <summary aria-controls="mobile-primary-navigation" aria-label="{{ __('Toggle navigation') }}"
                    class="flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:text-slate-200 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </summary>
                <nav id="mobile-primary-navigation"
                    class="absolute right-0 top-12 z-50 max-h-[80vh] w-[min(20rem,calc(100vw-2rem))] overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-xl dark:border-slate-700 dark:bg-slate-900"
                    aria-label="{{ __('Mobile navigation') }}">
            <div class="space-y-1">
                <p class="px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ __('Language') }}</p>
                @foreach ($getlangSet as $code => $language)
                    <a href="{{ route('lang.setLang', $code) }}"
                        @class(['block rounded-lg px-3 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800', 'font-semibold text-blue-700 dark:text-blue-300' => app()->getLocale() === $code, 'text-slate-700 dark:text-slate-200' => app()->getLocale() !== $code])>
                        {{ $language }}
                    </a>
                @endforeach
                <div class="my-2 border-t border-slate-100 dark:border-slate-800"></div>
                <a href="{{ route('domainview.index', ['groupid' => '0']) }}" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('header.rootdomaintool') }}</a>
                <a href="{{ route('help.about') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('help.about') }}</a>
                <a href="{{ route('help.menu') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('help.menu') }}</a>
                @auth
                    <a href="{{ route('admin.profile.edit') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('profile.title') }}</a>
                    <a href="{{ route('dashboard') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('dashboard.dashboard') }}</a>
                    <form method="POST" action="{{ route('logout') }}" class="px-3 py-1">
                        @csrf
                        <button type="submit" class="w-full rounded-lg py-2 text-left text-sm font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30">{{ __('auth.logout') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('auth.login') }}</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('auth.register') }}</a>
                    @endif
                @endauth
                <a href="{{ route('message.index') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('message.message') }}</a>
                </div>
                </nav>
            </details>
        </div>
    </div>
</header>