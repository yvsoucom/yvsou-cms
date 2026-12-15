<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\User;
use App\Services\ConstantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_role_is_recognized_without_granting_admin_to_regular_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);

        self::assertTrue($admin->isAdmin());
        self::assertFalse($member->isAdmin());
    }

    public function test_password_and_remember_token_are_hidden_from_serialized_user_data(): void
    {
        $user = User::factory()->create([
            'password' => 'plain-text-never-serialized',
            'remember_token' => 'remember-secret',
        ]);

        $serialized = $user->toArray();

        self::assertArrayNotHasKey('password', $serialized);
        self::assertArrayNotHasKey('remember_token', $serialized);
        self::assertSame($user->id, $serialized['id']);
    }

    public function test_admin_paper_management_follows_the_global_admin_rights_setting(): void
    {
        $previousSetting = ConstantService::$adminHasAllRights;
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);

        try {
            ConstantService::$adminHasAllRights = true;
            self::assertTrue($admin->canManagePaper(987654));
            self::assertFalse($member->canManagePaper(987654));

            ConstantService::$adminHasAllRights = false;
            self::assertFalse($admin->canManagePaper(987654));
        } finally {
            ConstantService::$adminHasAllRights = $previousSetting;
        }
    }
}
