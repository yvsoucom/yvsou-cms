{{--
 SPDX-FileCopyrightText:  (c) 2025  Hangzhou Domain Zones Technology Co., Ltd. 
 SPDX-FileContributor: Lican Huang
 @created 2025-09-05
*
* SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
* License: Dual Licensed – GPLv3 or Commercial
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* As an alternative to GPLv3, commercial licensing is available for organizations
* or individuals requiring proprietary usage, private modifications, or support.
*
* Contact: yvsoucom@gmail.com
* GPL License: https://www.gnu.org/licenses/gpl-3.0.html
*/
--}}
 
@extends('layouts.app')

@section('content')
    @include('post.partials.editor-form', [
        'formTitle' => __('post.Create New Post (Local File Reference)'),
        'submitLabel' => __('post.publish'),
        'action' => route('post.localstore'),
        'cancelUrl' => route('domainview.index', compact('groupid')),
        'isEdit' => false,
        'isLocal' => true,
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
