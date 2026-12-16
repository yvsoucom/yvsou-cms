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

@php
    $items = app(\\App\\Services\\PagelineService::class)->showNewPosts();
@endphp

<div>
    <h2 class="ui-panel-title mb-3">{{ __('headline.newposts') }}</h2>
    <div class="max-h-64 overflow-y-auto rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-muted)] p-3">
        <ul class="space-y-2">
            @forelse ($items as $item)
                <li>
                    <a href="{{ $item['url'] }}" class="text-sm font-medium text-blue-700 transition-colors hover:underline dark:text-blue-300">
                        {{ $item['title'] }}
                    </a>
                </li>
            @empty
                <li class="py-3 text-sm text-[var(--ui-text-muted)]">{{ __('headline.newposts') }}</li>
            @endforelse
        </ul>
    </div>
</div>