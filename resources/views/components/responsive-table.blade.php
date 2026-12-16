<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@props([
    'label' => __('Scrollable table'),
])

<div {{ $attributes->class(['w-full overflow-x-auto rounded-lg']) }} role="region" aria-label="{{ $label }}" tabindex="0">
    {{ $slot }}
</div>
