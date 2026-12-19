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
    <x-ui.page>
    <x-admin.page-heading :title="__('message.New Message to users')" />
    <x-ui.panel>
    <form action="{{ route('group.messagestore') }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="groupid" value="{{$groupid}}">
        @foreach ($userids as $userid)
            <input type="hidden" name="userids[]" value="{{ $userid }}">
        @endforeach

        <div>
            <label for="message" class="ui-form-label">
                {{ __('message.Message') }}
            </label>
            <textarea id="message" name="message" rows="5"
                class="ui-form-control"
                placeholder="Type your message here...">{{ old('message') }}</textarea>
            @error('message')
                <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex justify-end space-x-2">
            <button type="submit" class="ui-button ui-button-primary">
                {{ __('message.Send Message') }}
            </button>
        </div>
    </form>
    </x-ui.panel>
    </x-ui.page>
@endsection 