<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\PreventReinstall;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PreventReinstallTest extends TestCase
{
    public function test_installed_marker_redirects_install_requests_to_the_home_page(): void
    {
        $marker = storage_path('installed.lock');
        $markerExisted = File::exists($marker);
        $previousContents = $markerExisted ? File::get($marker) : null;
        File::ensureDirectoryExists(dirname($marker));
        File::put($marker, 'test-installed');

        try {
            $response = app(PreventReinstall::class)->handle(
                Request::create('/install'),
                static fn () => response('next middleware reached')
            );

            self::assertSame(302, $response->getStatusCode());
            self::assertSame('/', parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
        } finally {
            if ($markerExisted) {
                File::put($marker, (string) $previousContents);
            } else {
                File::delete($marker);
            }
        }
    }

    public function test_non_install_requests_continue_to_the_next_middleware(): void
    {
        $response = app(PreventReinstall::class)->handle(
            Request::create('/dashboard'),
            static fn () => response('continued', 202)
        );

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('continued', $response->getContent());
    }
}
