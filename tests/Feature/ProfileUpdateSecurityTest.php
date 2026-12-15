<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProfileUpdateSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_a_validated_alias_without_changing_privilege_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Profile User',
            'alias_name' => 'Old alias',
            'role' => 'user',
        ]);

        $response = $this->actingAs($user)->patch(route('admin.profile.update'), [
            'name' => 'Profile User',
            'alias_name' => 'New alias',
            'email' => $user->email,
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('admin.profile.edit'));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'alias_name' => 'New alias',
            'role' => 'user',
        ]);
    }

    public function test_profile_update_rejects_an_alias_that_is_not_a_string(): void
    {
        $user = User::factory()->create([
            'alias_name' => 'Keep this alias',
        ]);

        $response = $this->actingAs($user)
            ->from(route('admin.profile.edit'))
            ->patch(route('admin.profile.update'), [
                'name' => $user->name,
                'alias_name' => ['unexpected'],
                'email' => $user->email,
            ]);

        $response->assertRedirect(route('admin.profile.edit'));
        $response->assertSessionHasErrors('alias_name');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'alias_name' => 'Keep this alias',
        ]);
    }

    public function test_profile_update_rejects_an_overlong_alias_without_persisting_it(): void
    {
        $user = User::factory()->create([
            'alias_name' => 'Keep this alias',
        ]);

        $response = $this->actingAs($user)
            ->from(route('admin.profile.edit'))
            ->patch(route('admin.profile.update'), [
                'name' => $user->name,
                'alias_name' => str_repeat('x', 256),
                'email' => $user->email,
            ]);

        $response->assertRedirect(route('admin.profile.edit'));
        $response->assertSessionHasErrors('alias_name');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'alias_name' => 'Keep this alias',
        ]);
    }

    public function test_profile_update_requires_alias_instead_of_silently_clearing_it(): void
    {
        $user = User::factory()->create([
            'alias_name' => 'Keep this alias',
        ]);

        $response = $this->actingAs($user)
            ->from(route('admin.profile.edit'))
            ->patch(route('admin.profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
            ]);

        $response->assertRedirect(route('admin.profile.edit'));
        $response->assertSessionHasErrors('alias_name');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'alias_name' => 'Keep this alias',
        ]);
    }
}
