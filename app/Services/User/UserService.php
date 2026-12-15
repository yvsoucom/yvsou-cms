<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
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
 
declare(strict_types=1);

namespace App\Services\User;

use App\Models\User;
use App\Models\DomainName;
use App\Models\DomainGrantUser;
use App\Services\ApiTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public function create(array $data): User
    {
        return User::create([
            'name' => $data['name'] ?? '',
            'alias_name' => $data['alias_name'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
    }

    public function update(User $user, array $data): User
    {
        $passwordChanged = isset($data['password']);
        if ($passwordChanged) {
            $data['password'] = Hash::make($data['password']);
        }

        if (isset($data['email']) && $data['email'] !== $user->email) {
            $data['email_verified_at'] = null;
        }

        $user->fill($data);
        $user->save();

        if ($passwordChanged) {
            app(ApiTokenService::class)->revokeAll($user);
        }

        return $user->fresh();
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Remove stale access relationships while preserving authored CMS
            // content and historical attribution records.
            DomainName::query()->where('userid', (int) $user->id)->delete();
            DomainGrantUser::query()->where('userid', (int) $user->id)->delete();

            // Explicitly revoke credentials before the user row is removed.
            app(ApiTokenService::class)->revokeAll($user);
            $user->delete();
        });
    }

    public function find(int $id): ?User
    {
        return User::find($id);
    }

    public function paginate(int $perPage = 20)
    {
        return User::query()->paginate($perPage);
    }
}