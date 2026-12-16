<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props(['title' => null, 'description' => null])
<section {{ $attributes->class(['ui-panel']) }}>
    @if ($title || $description || isset($heading))
        <div class="ui-panel-heading">
            <div class="min-w-0">
                @if ($title)<h2 class="ui-panel-title">{{ $title }}</h2>@endif
                @if ($description)<p class="ui-description">{{ $description }}</p>@endif
                @if (isset($heading)){{ $heading }}@endif
            </div>
            @if (isset($actions))<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endif
        </div>
    @endif
    {{ $slot }}
</section>
