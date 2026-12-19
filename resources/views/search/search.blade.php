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
 

<form method="POST" action="{{ route('search.search') }}"
    class="domain-search-form space-y-4">
    @csrf
 
    <!-- Keyword Row -->
    <div class="space-y-2">
        <label for="keyword" class="ui-form-label">{{ __('search.keywordsearch') }}</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input type="text" name="keyword" id="keyword" placeholder="{{ __('search.inputkeyword') }}"
                class="ui-form-control min-w-0 flex-1">
            <button type="submit" name="action" value="keyword"
                class="ui-button ui-button-primary min-h-11 w-full shrink-0 sm:w-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd"
                        d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z"
                        clip-rule="evenodd" />
                </svg>
                Go
            </button>
        </div>
    </div>

    @auth
        <!-- My Keyword Row -->
        <div class="space-y-2">
            <label for="mykeyword"
                class="ui-form-label">{{ __('search.personalkeyword') }}</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input type="text" name="mykeyword" id="mykeyword" placeholder="{{ __('search.inputpersonalkeyword') }}"
                    class="ui-form-control min-w-0 flex-1">
                <button type="submit" name="action" value="mykeyword"
                    class="ui-button ui-button-primary min-h-11 w-full shrink-0 sm:w-auto">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                        <path
                            d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z" />
                    </svg>
                    Go
                </button>
            </div>
        </div>
    @endauth

    <!-- Directory Row -->
    <div class="space-y-2">
        <label for="dir" class="ui-form-label">{{ __('search.directorysearch') }}</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input type="text" name="dir" id="dir" placeholder="{{ __('search.inputdirectory') }}"
                class="ui-form-control min-w-0 flex-1">
            <button type="submit" name="action" value="dir"
                class="ui-button ui-button-primary min-h-11 w-full shrink-0 sm:w-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path d="M2 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v6a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" />
                </svg>
                Go
            </button>
        </div>
    </div>

    @auth
        <!-- Bottom Actions: All Directories & All Groups -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-6">
            <button type="submit" name="action" value="mydir"
                class="ui-button ui-button-secondary w-full min-h-11">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path d="M2 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v6a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" />
                    <path fill-rule="evenodd" d="M8 11a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                </svg>
                {{ __('search.alldirectory') }}
            </button>

            <button type="submit" name="action" value="mygroup"
                class="ui-button ui-button-secondary w-full min-h-11">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path
                        d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z" />
                </svg>
                {{ __('search.allgroup') }}
            </button>
        </div>
    @endauth
</form>
 