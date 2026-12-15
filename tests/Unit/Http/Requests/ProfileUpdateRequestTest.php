<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Requests;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class ProfileUpdateRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_accepts_the_current_users_own_email_address(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test']);
        $request = $this->makeRequest($user, [
            'name' => 'Updated Name',
            'email' => 'owner@example.test',
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        self::assertFalse($validator->fails());
    }

    public function test_it_rejects_an_email_address_already_used_by_another_user(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@example.test']);
        $request = $this->makeRequest($user, [
            'name' => 'Updated Name',
            'email' => 'taken@example.test',
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        self::assertTrue($validator->fails());
        self::assertArrayHasKey('email', $validator->errors()->toArray());
    }

    public function test_it_requires_a_valid_name_and_lowercase_email(): void
    {
        $user = User::factory()->create();
        $request = $this->makeRequest($user, [
            'name' => '',
            'email' => 'NOT-AN-EMAIL',
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        self::assertTrue($validator->fails());
        self::assertArrayHasKey('name', $validator->errors()->toArray());
        self::assertArrayHasKey('email', $validator->errors()->toArray());
    }

    private function makeRequest(User $user, array $input): ProfileUpdateRequest
    {
        $request = ProfileUpdateRequest::create('/profile', 'PATCH', $input);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));
        $request->setUserResolver(static fn () => $user);

        return $request;
    }
}
