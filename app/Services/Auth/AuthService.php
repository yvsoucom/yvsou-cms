<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2026-05-06
*
* SPDX-License-Identifier: GPL-3.0-or-later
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

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * One login token supports the first-party interactive application
     * across all resources. Resource-level permissions remain enforced by
     * the relevant controllers and domain/content authorization services.
     *
     * Keep tokens.manage exclusive to this primary credential; secondary
     * integration tokens remain explicitly scoped and cannot delegate it.
     *
     * @var array<int, string>
     */
    private const LOGIN_TOKEN_SCOPES = [
        'users.read',
        'users.write',
        'posts.read',
        'posts.write',
        'comments.read',
        'comments.write',
        'domains.read',
        'domains.write',
        'domains.permissions',
        'domains.members',
        'files.read',
        'files.write',
        'bookings.read',
        'bookings.write',
        'messages.read',
        'messages.write',
        'search.read',
        'settings.manage',
        'tokens.manage',
    ];

    public function __construct(
        private readonly ApiTokenService $tokenService
    ) {}

    public function login(string $email, string $password): array
    {
        $user = User::where('email', $email)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            throw new \Exception('Invalid credentials');
        }

        $token = $this->tokenService->issue(
            $user,
            'user',
            self::LOGIN_TOKEN_SCOPES,
            'login'
        );

        return [$user, $token];
    }

    public function logout(string $token): void
    {
        $this->tokenService->revoke($token);
    }
}