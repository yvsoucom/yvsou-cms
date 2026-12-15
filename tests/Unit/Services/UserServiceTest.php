<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\User\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class UserServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_persists_user_details_and_hashes_the_password(): void
    {
        $user = app(UserService::class)->create([
            'name' => 'Service User',
            'alias_name' => 'service-alias',
            'email' => 'service-user@example.test',
            'password' => 'strong-password',
        ]);

        self::assertInstanceOf(User::class, $user);
        self::assertSame('Service User', $user->name);
        self::assertSame('service-alias', $user->alias_name);
        self::assertTrue(Hash::check('strong-password', $user->password));
        self::assertNotSame('strong-password', $user->password);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'service-user@example.test',
        ]);
    }

    public function test_update_clears_email_verification_when_the_email_changes(): void
    {
        $user = User::factory()->create([
            'email' => 'old-address@example.test',
            'email_verified_at' => now(),
        ]);

        $updated = app(UserService::class)->update($user, [
            'email' => 'new-address@example.test',
        ]);

        self::assertSame('new-address@example.test', $updated->email);
        self::assertNull($updated->email_verified_at);
    }

    public function test_find_and_delete_operate_on_persisted_users(): void
    {
        $user = User::factory()->create();

        self::assertSame($user->id, app(UserService::class)->find($user->id)?->id);
        self::assertNull(app(UserService::class)->find(999999999));

        app(UserService::class)->delete($user);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
