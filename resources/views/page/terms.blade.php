<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <x-ui.page class="mx-auto max-w-4xl">
        <x-ui.panel>
            <div class="prose dark:prose-invert max-w-none">
                <p>{{ $aboutText }}</p>
            </div>
        </x-ui.panel>
    </x-ui.page>
@endsection
