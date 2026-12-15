<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_changes_profile_fields_and_resets_email_verification_when_email_changes(): void
    {
        $user = User::factory()->create([
            'email' => 'before@example.test',
            'email_verified_at' => now(),
            'alias_name' => 'Before',
        ]);

        $this->actingAs($user)
            ->patch(route('admin.profile.update'), [
                'name' => 'Updated Name',
                'email' => 'after@example.test',
                'alias_name' => 'Updated Alias',
            ])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('status', 'profile-updated');

        $user->refresh();
        self::assertSame('Updated Name', $user->name);
        self::assertSame('after@example.test', $user->email);
        self::assertSame('Updated Alias', $user->alias_name);
        self::assertNull($user->email_verified_at);
    }

    public function test_profile_update_preserves_email_verification_when_email_is_unchanged(): void
    {
        $verifiedAt = now()->subDay();
        $user = User::factory()->create([
            'email' => 'same@example.test',
            'email_verified_at' => $verifiedAt,
        ]);

        $this->actingAs($user)
            ->patch(route('admin.profile.update'), [
                'name' => 'Renamed User',
                'email' => 'same@example.test',
                'alias_name' => 'same-alias',
            ])
            ->assertRedirect(route('admin.profile.edit'));

        self::assertSame($verifiedAt->timestamp, $user->fresh()->email_verified_at->timestamp);
    }

    public function test_account_deletion_requires_the_current_password_and_removes_the_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('admin.profile.destroy'), ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->actingAs($user)
            ->delete(route('admin.profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
