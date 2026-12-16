<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props([
    'title',
    'description' => null,
    'eyebrow' => null,
])

<header class="admin-page-heading">
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="admin-eyebrow">{{ $eyebrow }}</p>
        @endif
        <h1 class="admin-page-title">{{ $title }}</h1>
        @if ($description)
            <p class="admin-page-description">{{ $description }}</p>
        @endif
    </div>

    @if (isset($actions))
        <div class="flex flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</header>
