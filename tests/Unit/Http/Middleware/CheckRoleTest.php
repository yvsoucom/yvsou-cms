<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\CheckRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CheckRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_allows_requests_when_no_role_is_required(): void
    {
        Auth::logout();
        $response = (new CheckRole())->handle(
            Request::create('/public'),
            static fn () => response('allowed')
        );

        self::assertSame('allowed', $response->getContent());
    }

    public function test_it_redirects_guests_to_login_when_a_role_is_required(): void
    {
        Auth::logout();

        $response = (new CheckRole())->handle(
            Request::create('/admin'),
            static fn () => response('should not be reached'),
            'admin'
        );

        self::assertSame(route('login'), $response->headers->get('Location'));
    }

    public function test_it_rejects_authenticated_users_with_the_wrong_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        try {
            (new CheckRole())->handle(
                Request::create('/admin'),
                static fn () => response('should not be reached'),
                'admin'
            );
            self::fail('A non-admin user must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_it_passes_requests_for_users_with_the_required_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $response = (new CheckRole())->handle(
            Request::create('/admin'),
            static fn () => response('authorized'),
            'admin'
        );

        self::assertSame('authorized', $response->getContent());
    }
}
