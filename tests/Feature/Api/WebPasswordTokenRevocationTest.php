<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Feature\\Api;

use App\\Models\\User;
use App\\Services\\ApiTokenService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Support\\Facades\\Password;
use Tests\\TestCase;

final class WebPasswordTokenRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_website_password_change_revokes_existing_api_tokens(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['posts.read'], 'website-password-change');

        $this->actingAs($user)->put('/password', [
            'current_password' => 'old-password-123',
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $token),
            'is_revoked' => true,
        ]);
    }

    public function test_password_reset_revokes_existing_api_tokens(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['posts.read'], 'password-reset');

        $resetToken = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'new-password-789',
            'password_confirmation' => 'new-password-789',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseHas('api_tokens', [
            'token_hash' => hash('sha256', $token),
            'is_revoked' => true,
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'password-revocation-' . uniqid(),
            'alias_name' => 'password-revocation-' . uniqid(),
            'email' => 'password-revocation-' . uniqid() . '@example.test',
            'password' => Hash::make('old-password-123'),
            'role' => 'user',
        ]);
    }
}
