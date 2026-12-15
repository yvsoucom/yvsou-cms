<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\HttpApiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HttpApiServiceTest extends TestCase
{
    public function test_it_calls_an_exact_allowlisted_https_host_and_returns_json(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.test']]);
        Http::fake([
            'https://api.example.test/v1/status*' => Http::response(['status' => 'ok'], 200),
        ]);

        $result = app(HttpApiService::class)->callRemote(
            'https://api.example.test/v1/status',
            ['verbose' => true]
        );

        self::assertSame(['status' => 'ok'], $result);
        Http::assertSent(fn ($request): bool =>
            $request->url() === 'https://api.example.test/v1/status?verbose=1'
        );
    }

    public function test_it_rejects_non_allowlisted_hosts_without_sending_a_request(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.test']]);
        Http::fake();

        $result = app(HttpApiService::class)->callRemote('https://attacker.example.test/data');

        self::assertSame([
            'error' => true,
            'message' => 'Remote API host is not permitted.',
        ], $result);
        Http::assertNothingSent();
    }

    public function test_it_rejects_http_and_nonstandard_ports(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.test']]);

        self::assertTrue(app(HttpApiService::class)->callRemote('http://api.example.test/data')['error']);
        self::assertTrue(app(HttpApiService::class)->callRemote('https://api.example.test:8443/data')['error']);
    }

    public function test_non_successful_remote_responses_return_a_sanitized_error(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.test']]);
        Http::fake([
            'https://api.example.test/v1/status' => Http::response(['secret' => 'not exposed'], 503),
        ]);

        self::assertSame([
            'error' => true,
            'message' => 'Remote API request failed.',
            'status' => 503,
        ], app(HttpApiService::class)->callRemote('https://api.example.test/v1/status'));
    }
}
