<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
?>
@extends('layouts.app')

@section('content')
    <main class="domain-workspace">
        <header class="domain-page-header">
            <div class="domain-title-block">
                <p class="domain-eyebrow">{{ __('Domain workspace') }}</p>
                <h1 class="domain-title">{{ filled($domaintitle) ? $domaintitle : $groupid }}</h1>
                @if (!empty($domaindescription))
                    <p class="domain-description">{{ $domaindescription }}</p>
                @endif
                <div class="domain-id-row">
                    <span>{{ __('Domain ID') }}</span>
                    <code>{{ $groupid }}</code>
                </div>
            </div>

            <div class="domain-primary-actions">
                @if (isset($viewdomainposts))
                    <form id="view-post-form" action="{{ $viewdomainposts->url }}" method="GET">
                        @csrf
                        <button type="submit" class="domain-button domain-button-secondary">
                            <span aria-hidden="true">📄</span>{{ __('domain.viewpost') ?? 'View Domain Posts' }}
                        </button>
                    </form>
                @endif

                @if ($createpost !== null)
                    <form id="create-post-form" action="{{ route('post.create', compact('groupid')) }}" method="GET">
                        @csrf
                        <input type="hidden" name="groupid" value="{{ $groupid }}">
                        <button type="submit" class="domain-button domain-button-primary">
                            <span aria-hidden="true">✍️</span>{{ __('domain.createpost') ?? 'Create New Post' }}
                        </button>
                    </form>
                @endif

                @if ($createlocalpost !== null)
                    <form id="create-local-post-form" action="{{ route('post.localcreate', compact('groupid')) }}" method="GET">
                        @csrf
                        <input type="hidden" name="groupid" value="{{ $groupid }}">
                        <button type="submit" class="domain-button domain-button-primary">
                            <span aria-hidden="true">✍️</span>{{ __('domain.createlocalpost') ?? 'Create New Local Post' }}
                        </button>
                    </form>
                @endif
            </div>
        </header>

        @if (session('message'))
            <x-alert type="info">{{ session('message') }}</x-alert>
        @endif
        @if (session('success'))
            <x-alert type="success">{{ session('success') }}</x-alert>
        @endif

        <section class="domain-toolbar" aria-label="{{ __('Domain actions') }}">
            @if ($canCreateChild || $canManageDomain)
            <div x-data="{ open: false }" class="domain-menu">
                <button type="button" @click="open = !open" @click.outside="open = false"
                    :aria-expanded="open.toString()" aria-haspopup="true"
                    class="domain-menu-trigger">
                    <span aria-hidden="true">📁</span>{{ __('domain.manage') }}
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 011.08 1.04l-4.25 4.25a.75.75 0 01-1.08 0L5.25 8.27a.75.75 0 01-.02-1.06z" clip-rule="evenodd" />
                    </svg>
                </button>
                <div x-show="open" x-transition x-cloak class="domain-menu-panel">
                    @if ($canCreateChild)
                        <a href="{{ route('domainview.createsub', ['groupid' => $groupid]) }}" class="domain-menu-link">
                            ✏️ {{ __('domain.createsub') }}
                        </a>
                    @endif
                    @if ($canManageDomain)
                        <a href="{{ route('domainview.editdomain', ['groupid' => $groupid]) }}" class="domain-menu-link">
                            ✏️ {{ __('domain.editdomain') }}
                        </a>
                        <form method="GET" action="{{ route('domainview.rights.show', compact('groupid')) }}">
                            @csrf
                            <input type="hidden" name="groupid" value="{{ $groupid }}">
                            <button type="submit" class="domain-menu-link domain-menu-button">
                                🛡️ {{ __('domain.editrights') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            @endif

            @if ($canManageDomain)
            <div x-data="{ open: false }" class="domain-menu">
                <button type="button" @click="open = !open" @click.outside="open = false"
                    :aria-expanded="open.toString()" aria-haspopup="true"
                    class="domain-menu-trigger">
                    <span aria-hidden="true">👥</span>{{ __('domain.group') }}
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 011.08 1.04l-4.25 4.25a.75.75 0 01-1.08 0L5.25 8.27a.75.75 0 01-.02-1.06z" clip-rule="evenodd" />
                    </svg>
                </button>
                @php
                    $groupActions = [
                        ['route' => 'groupmessage', 'label' => __('domain.broadcastmsg')],
                        ['route' => 'sendMessage2Users', 'label' => __('domain.sendMessage2Users')],
                        ['route' => 'approvegroup', 'label' => __('domain.approvegroup')],
                    ];
                @endphp
                <div x-show="open" x-transition x-cloak class="domain-menu-panel">
                    @foreach ($groupActions as $action)
                        <form method="GET" action="{{ route('group.' . $action['route']) }}">
                            @csrf
                            <input type="hidden" name="groupid" value="{{ $groupid }}">
                            <button type="submit" class="domain-menu-link domain-menu-button">
                                {{ $action['label'] }}
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
            @endif
        </section>

        <div class="domain-overview-grid">
            <section class="domain-card" aria-labelledby="domain-membership-heading">
                <div class="domain-card-heading">
                    <div>
                        <h2 id="domain-membership-heading">{{ __('domain.groupstatus') }}</h2>
                        <p>{{ __('Membership and participation status for this domain.') }}</p>
                    </div>
                </div>

                <div class="domain-stat-grid">
                    <div class="domain-stat-card">
                        <span class="domain-stat-label">👤 {{ __('domain.joined') }}</span>
                        <strong class="domain-stat-value">{{ $joincounts['joinnumbers'] ?? 0 }}</strong>
                    </div>
                    <div class="domain-stat-card">
                        <span class="domain-stat-label">⏳ {{ __('domain.pending') }}</span>
                        <strong class="domain-stat-value">{{ $joincounts['pendingUsers'] ?? 0 }}</strong>
                    </div>
                    <div class="domain-stat-card">
                        <span class="domain-stat-label">🚫 {{ __('domain.blocked') }}</span>
                        <strong class="domain-stat-value">{{ $joincounts['blockedUsers'] ?? 0 }}</strong>
                    </div>
                </div>

                @if (auth()->check())
                    @php
                        $joinStatus = \App\Models\DomainName::getJoinStatus($groupid);
                    @endphp

                    <div class="domain-membership-actions">
                        @if ($joinStatus === -1)
                            <form method="POST" action="{{ route('group.joingroup', $groupid) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="domain-button domain-button-primary">{{ __('domain.joingroup') }}</button>
                            </form>
                        @elseif ($joinStatus === 2)
                            <div class="domain-status-message domain-status-pending">{{ __('domain.join_pending') }}</div>
                            <form method="POST" action="{{ route('group.quitgroup', $groupid) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="domain-button domain-button-secondary">{{ __('domain.cancel_join_request') }}</button>
                            </form>
                        @elseif ($joinStatus === 1)
                            <div class="domain-status-message domain-status-blocked">{{ __('domain.join_blocked') }}</div>
                        @elseif ($joinStatus === 0)
                            <x-confirm-dialog
                                name="leave-domain"
                                :action="route('group.quitgroup', $groupid)"
                                method="PATCH"
                                :title="__('Leave this domain?')"
                                :message="__('You will leave this domain and may need to request access again.')"
                                :trigger-label="__('domain.quitgroup')"
                                :confirm-label="__('domain.quitgroup')"
                            />
                        @endif
                    </div>
                @endif
            </section>

            <section class="domain-card" aria-labelledby="domain-visibility-heading">
                <div class="domain-card-heading">
                    <div>
                        <h2 id="domain-visibility-heading">{{ __('Domain visibility') }}</h2>
                        <p>{{ __('Choose whether this group is public or private.') }}</p>
                    </div>
                </div>

                @if ($canManageDomain)
                    @if (!auth()->user()->withDomainPublicStatus($groupid))
                        <form method="POST" action="{{ route('group.setprivate') }}">
                            @csrf
                            <input type="hidden" name="groupid" value="{{ $groupid }}">
                            <button type="submit" class="domain-button domain-button-primary">{{ __('domain.setprivate') }}</button>
                        </form>
                    @else
                        <x-confirm-dialog
                            name="make-domain-public"
                            :action="route('group.setpublic')"
                            :title="__('Make this domain public?')"
                            :message="__('This change will make the domain visible to everyone.')"
                            :trigger-label="__('domain.setpublic')"
                            :confirm-label="__('domain.setpublic')"
                        >
                            <x-slot:fields>
                                <input type="hidden" name="groupid" value="{{ $groupid }}">
                            </x-slot:fields>
                        </x-confirm-dialog>
                    @endif
                @else
                    <p class="domain-muted-text">{{ __('Only the domain owner or an administrator can change visibility.') }}</p>
                @endif
            </section>
        </div>

        <section class="domain-card" aria-labelledby="domain-applications-heading">
            <div class="domain-card-heading">
                <div>
                    <h2 id="domain-applications-heading">{{ __('domain.applications') }}</h2>
                    <p>{{ __('Tools and applications available in this domain.') }}</p>
                </div>
            </div>

            <div class="domain-application-grid">
                @forelse (get_all_plugins() as $plugin)
                    @if (!empty($plugin['menus']))
                        @php
                            $menu = $plugin['menus'];
                            $icon = $menu['icon'] ?? '🧩';
                            $name = __($plugin['slug'] . '::menu.' . $menu['name']);
                            $routeName = 'plugins.' . $plugin['slug'] . '.index';
                        @endphp
                        <a href="{{ route($routeName) }}" class="domain-application-link">
                            <span class="domain-application-icon" aria-hidden="true">{{ $icon }}</span>
                            <span>{{ $name }}</span>
                            <span class="domain-application-arrow" aria-hidden="true">→</span>
                        </a>
                    @endif
                @empty
                    <p class="domain-muted-text">{{ __('No applications are currently available.') }}</p>
                @endforelse
            </div>
        </section>

        <section class="domain-card" aria-labelledby="domain-location-heading">
            <div class="domain-card-heading">
                <div>
                    <h2 id="domain-location-heading">{{ __('Domain location') }}</h2>
                    <p>{{ __('Current position in the domain hierarchy.') }}</p>
                </div>
            </div>
            <nav class="domain-breadcrumb" aria-label="{{ __('Domain breadcrumb') }}">
                {!! $domainlinks !!}
                <span class="domain-breadcrumb-current">{{ $groupid }}</span>
            </nav>
        </section>

        <section class="domain-card" aria-labelledby="domain-subdomains-heading">
            <div class="domain-card-heading">
                <div>
                    <h2 id="domain-subdomains-heading">{{ __('domain.subdomains') }}</h2>
                    <p>{{ count($subdomain) }} {{ __('subdomains') }}</p>
                </div>
            </div>

            @if (count($subdomain) > 0)
                <ul class="domain-subdomain-list">
                    @foreach ($subdomain as $sub)
                        <li class="domain-subdomain-item">
                            <div class="domain-subdomain-main">
                                <a href="{{ $sub['domainViewUrl'] }}" class="domain-subdomain-title">{{ $sub['title'] }}</a>
                                <span class="domain-subdomain-owner">{{ __('Owned by') }} {{ $sub['owner'] }}</span>
                            </div>
                            <a href="{{ $sub['subPostViewUrl'] }}" class="domain-subdomain-post-link">
                                {{ __('View Subdomain Posts') }} <span aria-hidden="true">→</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="domain-muted-text">{{ __('No subdomains are available in this domain yet.') }}</p>
            @endif
        </section>
    </main>
@endsection
