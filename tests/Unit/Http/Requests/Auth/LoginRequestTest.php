<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Requests\Auth;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LoginRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_a_valid_email_and_password(): void
    {
        $request = $this->makeRequest([
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        self::assertTrue($validator->fails());
        self::assertArrayHasKey('email', $validator->errors()->toArray());
        self::assertArrayHasKey('password', $validator->errors()->toArray());
    }

    public function test_throttle_key_normalizes_email_and_includes_the_client_ip(): void
    {
        $request = $this->makeRequest(['email' => 'USER@Example.Test']);
        $request->server->set('REMOTE_ADDR', '192.0.2.10');

        self::assertSame('user@example.test|192.0.2.10', $request->throttleKey());
    }

    public function test_failed_authentication_increments_the_rate_limiter(): void
    {
        $request = $this->makeRequest([
            'email' => 'missing@example.test',
            'password' => 'incorrect-password',
        ]);
        RateLimiter::clear($request->throttleKey());

        try {
            $request->authenticate();
            self::fail('Invalid credentials must fail authentication.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('email', $exception->errors());
        }

        self::assertSame(1, RateLimiter::attempts($request->throttleKey()));
        RateLimiter::clear($request->throttleKey());
    }

    private function makeRequest(array $input): LoginRequest
    {
        $request = LoginRequest::create('/login', 'POST', $input);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));
        $request->server->set('REMOTE_ADDR', '192.0.2.10');

        return $request;
    }
}
