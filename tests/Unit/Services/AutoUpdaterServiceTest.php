<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AutoUpdaterService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AutoUpdaterServiceTest extends TestCase
{
    public function test_it_returns_the_latest_release_metadata_from_github(): void
    {
        config([
            'version.github_repo' => 'example/yvsou-cms',
            'version.app_version' => '1.0.0',
        ]);
        Http::fake([
            'https://api.github.com/repos/example/yvsou-cms/releases/latest' => Http::response([
                'tag_name' => '2.0.0',
                'name' => 'Release 2',
            ], 200),
        ]);

        $release = app(AutoUpdaterService::class)->checkLatestVersion();

        self::assertSame('2.0.0', $release['tag_name']);
        self::assertSame('Release 2', $release['name']);
        Http::assertSent(fn ($request): bool =>
            $request->url() === 'https://api.github.com/repos/example/yvsou-cms/releases/latest'
        );
    }

    public function test_it_returns_null_when_github_release_lookup_fails(): void
    {
        config(['version.github_repo' => 'example/yvsou-cms']);
        Http::fake([
            'https://api.github.com/repos/example/yvsou-cms/releases/latest' => Http::response([], 503),
        ]);

        self::assertNull(app(AutoUpdaterService::class)->checkLatestVersion());
    }

    public function test_it_reports_outdated_status_using_the_latest_tag(): void
    {
        config([
            'version.github_repo' => 'example/yvsou-cms',
            'version.app_version' => '1.0.0',
        ]);
        Http::fake([
            'https://api.github.com/repos/example/yvsou-cms/releases/latest' => Http::response([
                'tag_name' => '2.0.0',
            ], 200),
        ]);

        self::assertSame([
            'outdated' => true,
            'latest' => '2.0.0',
            'current' => '1.0.0',
        ], app(AutoUpdaterService::class)->isOutdated());
    }

    public function test_it_fails_closed_when_release_metadata_has_no_tag(): void
    {
        config([
            'version.github_repo' => 'example/yvsou-cms',
            'version.app_version' => '1.0.0',
        ]);
        Http::fake([
            'https://api.github.com/repos/example/yvsou-cms/releases/latest' => Http::response([
                'name' => 'Malformed release',
            ], 200),
        ]);

        self::assertSame([
            'outdated' => false,
            'latest' => null,
            'current' => '1.0.0',
        ], app(AutoUpdaterService::class)->isOutdated());
    }
}
