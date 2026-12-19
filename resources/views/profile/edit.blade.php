<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.admin')

@section('admin-breadcrumb', __('profile.title'))

@section('admin-content')
    <x-ui.page>
        <x-admin.page-heading
            :title="__('profile.title')"
            :description="__('Manage your account information, password, and account settings.')"
        />

        <div class="max-w-4xl space-y-5">
            <x-ui.panel>
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </x-ui.panel>

            <x-ui.panel>
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </x-ui.panel>

            <x-ui.panel>
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </x-ui.panel>
        </div>
    </x-ui.page>
@endsection
