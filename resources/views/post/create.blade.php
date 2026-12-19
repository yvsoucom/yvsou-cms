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
    @include('post.partials.editor-form', [
        'formTitle' => __('post.Create New Post'),
        'submitLabel' => __('post.publish'),
        'action' => route('post.store'),
        'cancelUrl' => route('domainview.index', compact('groupid')),
        'isEdit' => false,
        'isLocal' => false,
    ])
@endsection

@push('styles')
    <script>window.shouldLoadEditor = true;</script>
    @vite('resources/css/editor.css')
@endpush

@push('scripts')
    <script>
        window.trumbowygSvgPath = "{{ asset('build/icons/vendor/trumbowyg/icons.svg') }}";
        window.shouldLoadEditor = true;
    </script>
    @vite('resources/js/editor.js')
@endpush
