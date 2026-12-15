<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertOk();
    }

    public function test_new_users_can_register_with_a_hashed_password_and_unverified_email(): void
    {
        Notification::fake();

        $password = 'Strong-Passw0rd!';
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('users', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'email_verified_at' => null,
        ]);

        $storedPassword = \App\Models\User::query()
            ->where('email', 'test@example.com')
            ->value('password');

        self::assertIsString($storedPassword);
        self::assertNotSame($password, $storedPassword);
        self::assertTrue(Hash::check($password, $storedPassword));
    }

    public function test_registration_rejects_an_existing_email_address(): void
    {
        \App\Models\User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $response = $this->from('/register')->post('/register', [
            'name' => 'Another User',
            'email' => 'existing@example.com',
            'password' => 'Strong-Passw0rd!',
            'password_confirmation' => 'Strong-Passw0rd!',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('email');
        self::assertGuest('web');
        self::assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_malformed_email_addresses(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Test User',
            'email' => 'not-an-email',
            'password' => 'Strong-Passw0rd!',
            'password_confirmation' => 'Strong-Passw0rd!',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('email');
        self::assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_passwords_below_the_default_minimum_length(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Test User',
            'email' => 'short-password@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('password');
        self::assertGuest('web');
        $this->assertDatabaseMissing('users', ['email' => 'short-password@example.com']);
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Strong-Passw0rd!',
            'password_confirmation' => 'Different-Passw0rd!',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('password');
        self::assertGuest('web');
        self::assertDatabaseMissing('users', [
            'email' => 'test@example.com',
        ]);
    }
}
