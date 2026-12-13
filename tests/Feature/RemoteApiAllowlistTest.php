<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\HttpApiService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RemoteApiAllowlistTest extends TestCase
{
    #[Test]
    public function it_rejects_private_and_unlisted_hosts_without_sending_a_request(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.com']]);
        Http::fake();

        $result = app(HttpApiService::class)->callRemote('https://127.0.0.1/latest');

        self::assertTrue($result['error']);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_rejects_nonstandard_https_ports_even_for_allowlisted_hosts(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.com']]);
        Http::fake();

        $result = app(HttpApiService::class)->callRemote('https://api.example.com:8443/status');

        self::assertTrue($result['error']);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_uses_the_upgrade_safe_allowlist_when_legacy_services_config_has_no_remote_api_key(): void
    {
        config([
            'services.remote_api' => [],
            'remote_api.allowed_hosts' => ['api.example.com'],
        ]);
        Http::fake([
            'https://api.example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $result = app(HttpApiService::class)->callRemote('https://api.example.com/status');

        self::assertSame(['ok' => true], $result);
        Http::assertSent(static fn (ClientRequest $request): bool =>
            $request->url() === 'https://api.example.com/status'
        );
    }

    #[Test]
    public function it_calls_only_an_exact_allowlisted_https_host(): void
    {
        config(['services.remote_api.allowed_hosts' => ['api.example.com']]);
        Http::fake([
            'https://api.example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $result = app(HttpApiService::class)->callRemote('https://api.example.com/status');

        self::assertSame(['ok' => true], $result);
        Http::assertSent(static fn (ClientRequest $request): bool =>
            $request->url() === 'https://api.example.com/status'
        );
    }
}
