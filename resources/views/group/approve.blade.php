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
    <x-ui.panel>
    <div class="ui-table-scroll">
    <form method="POST" action="{{ route('group.storeapprove') }}">
    @csrf
    <input type="hidden" name="groupid" value="{{$groupid}}">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
      <thead class="bg-gray-50 dark:bg-gray-800">
      <tr>
        <th class="px-4 py-2">
        <input type="checkbox" id="select-all" class="form-checkbox h-5 w-5 text-blue-600 dark:text-blue-500 dark:bg-gray-700 dark:border-gray-600">
        </th>
        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
        {{ __('domain.User ID') }} 
        </th>
        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
        {{ __('domain.Name') }} 
        </th>
        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
        {{ __('domain.Email') }} 
        </th>
      </tr>
      </thead>
      <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">

      @foreach ($users as $user)
      <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
      <td class="px-4 py-2">
      <input type="checkbox" name="selected_users[]" value="{{ $user->id }}"
        class="form-checkbox h-5 w-5 text-blue-600 dark:text-blue-500 dark:bg-gray-700 dark:border-gray-600">
      </td>
      <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-200">{{ $user->id }}</td>
      <td class="px-4 py-2 text-sm text-gray-900 dark:text-gray-200">{{ $user->name }}</td>
      <td class="px-4 py-2 text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</td>
      </tr>
    @endforeach

      </tbody>
    </table>

    <div class="mt-4">
      <button type="submit" class="ui-button ui-button-primary">
      {{ __('domain.Submit Selected') }} 
      </button>
    </div>
    </form>
    </div>
    </x-ui.panel>
  </x-ui.page>

@endsection

<script>
  // Select/Deselect all checkboxes
  document.getElementById('select-all').addEventListener('click', function (event) {
    const checkboxes = document.querySelectorAll('input[name="selected_users[]"]');
    checkboxes.forEach(cb => cb.checked = event.target.checked);
  });
</script> 