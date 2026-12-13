<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\User\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ApiUserPasswordTokenRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_change_revokes_all_existing_api_tokens(): void
    {
        $user = User::query()->create([
            'name' => 'password-change-user',
            'alias_name' => 'password-change-user',
            'email' => 'password-change-'.uniqid().'@example.test',
            'password' => Hash::make('old-password'),
            'role' => 'user',
        ]);

        $tokens = app(ApiTokenService::class);
        $tokens->issue($user, 'user', ['users.read'], 'first');
        $tokens->issue($user, 'user', ['posts.read'], 'second');

        app(UserService::class)->update($user, ['password' => 'new-password-123']);

        $this->assertDatabaseHas('api_tokens', [
            'user_id' => $user->id,
            'is_revoked' => true,
        ]);

        self::assertSame(2, DB::table('api_tokens')->where('user_id', $user->id)->where('is_revoked', true)->count());
    }
}
