<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\LoopbackPluginHealthChecker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LoopbackPluginHealthCheckerTest extends TestCase
{
    public function test_it_accepts_only_successful_health_response_from_loopback(): void
    {
        Http::fake(['http://127.0.0.1:9010/health' => Http::response(['status' => 'ok'], 200)]);

        self::assertTrue((new LoopbackPluginHealthChecker())->isHealthy('http://127.0.0.1:9010'));
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:9010/health');
    }

    public function test_it_rejects_non_loopback_and_non_http_urls_without_requesting_them(): void
    {
        Http::fake();

        $checker = new LoopbackPluginHealthChecker();

        self::assertFalse($checker->isHealthy('http://example.com:9010'));
        self::assertFalse($checker->isHealthy('https://127.0.0.1:9010'));
        self::assertFalse($checker->isHealthy('http://127.0.0.1:9010/private'));
        self::assertFalse($checker->isHealthy('http://127.0.0.1:9010?redirect=https://example.com'));
        Http::assertNothingSent();
    }

    public function test_it_rejects_redirects_and_unhealthy_payloads(): void
    {
        Http::fake([
            'http://127.0.0.1:9011/health' => Http::response('', 302),
            'http://127.0.0.1:9012/health' => Http::response(['status' => 'starting'], 200),
        ]);

        $checker = new LoopbackPluginHealthChecker();

        self::assertFalse($checker->isHealthy('http://127.0.0.1:9011'));
        self::assertFalse($checker->isHealthy('http://127.0.0.1:9012'));
    }
}
