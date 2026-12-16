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
<li class="domain-tree-node">
    @php
        $groupid = $domain['groupid'];
        $name = $domain['name'];
        $hasChildren = !empty($children[$groupid] ?? []);
        $isExpanded = in_array($groupid, $expanded);
    @endphp

    <div class="domain-tree-row">
        @if ($hasChildren)
            <button
                type="button"
                wire:click="toggle('{{ $groupid }}')"
                class="domain-tree-toggle"
                aria-label="{{ $isExpanded ? 'Collapse' : 'Expand' }} domain {{ strip_tags($name) }}"
                aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
            >
                <span aria-hidden="true">{{ $isExpanded ? '−' : '+' }}</span>
            </button>
        @else
            <span class="domain-tree-toggle-placeholder" aria-hidden="true"></span>
        @endif

        <span class="domain-tree-label">{!! $name !!}</span>
    </div>

    @if ($isExpanded && $hasChildren)
        <ul class="domain-tree-children">
            @foreach ($children[$groupid] as $childGroupid)
                @php
                    $childName = (new App\Services\DomainService())->get_joinLink_by_uniqid($childGroupid);
                @endphp
                @include('livewire.partials.domain_node', [
                    'domain' => ['groupid' => $childGroupid, 'name' => $childName],
                    'children' => $children,
                    'expanded' => $expanded,
                ])
            @endforeach
        </ul>
    @endif
</li>
