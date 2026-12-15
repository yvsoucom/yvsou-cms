<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\DomainSearchDir;
use App\Models\DomainSearchKey;
use App\Models\DomainUserSearchKey;
use App\Models\User;
use App\Services\SearchUrlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class SearchUrlServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_keyword_history_uses_the_current_language_and_user(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        DomainUserSearchKey::query()->create([
            'userid' => $user->id, 'lang' => 30, 'keyword' => 'alpha', 'numbers' => 2,
        ]);
        DomainUserSearchKey::query()->create([
            'userid' => $user->id, 'lang' => 30, 'keyword' => 'beta', 'numbers' => 5,
        ]);
        DomainUserSearchKey::query()->create([
            'userid' => $otherUser->id, 'lang' => 30, 'keyword' => 'other-user', 'numbers' => 99,
        ]);

        Auth::login($user);

        self::assertSame('beta', app(SearchUrlService::class)->searchMyKeywordRecord('history'));
    }

    public function test_personal_keyword_updates_increment_only_the_matching_user_and_language(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $mine = DomainUserSearchKey::query()->create([
            'userid' => $user->id, 'lang' => 30, 'keyword' => 'alpha', 'numbers' => 2,
        ]);
        $other = DomainUserSearchKey::query()->create([
            'userid' => $otherUser->id, 'lang' => 30, 'keyword' => 'alpha', 'numbers' => 7,
        ]);

        Auth::login($user);
        app(SearchUrlService::class)->updateMyKeywordRecord(' alpha ');

        self::assertSame(3, $mine->fresh()->numbers);
        self::assertSame(7, $other->fresh()->numbers);
    }

    public function test_global_keyword_and_directory_history_use_numeric_language_ids(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create();
        Auth::login($user);

        $keyword = DomainSearchKey::query()->create([
            'lang' => 30, 'keyword' => 'cms', 'numbers' => 4,
        ]);
        $otherLanguage = DomainSearchKey::query()->create([
            'lang' => 1, 'keyword' => 'cms', 'numbers' => 9,
        ]);
        $directory = DomainSearchDir::query()->create([
            'lang' => 30, 'directory' => 'root.1', 'numbers' => 3,
        ]);

        $service = app(SearchUrlService::class);
        $service->updateKeywordRecord(' cms ');
        $service->updateDirsRecord(' root.1 ');

        self::assertSame(5, $keyword->fresh()->numbers);
        self::assertSame(9, $otherLanguage->fresh()->numbers);
        self::assertSame(4, $directory->fresh()->numbers);
        self::assertSame('cms', $service->searchKeywordRecord('query'));
        self::assertSame('root.1', $service->searchDirRecord('query'));
    }

    public function test_missing_search_history_returns_null_and_anonymous_updates_are_ignored(): void
    {
        Auth::logout();
        $service = app(SearchUrlService::class);

        self::assertNull($service->searchMyKeywordRecord('query'));
        self::assertNull($service->searchKeywordRecord('query'));
        self::assertNull($service->searchDirRecord('query'));
        $service->updateMyKeywordRecord('query');
        $service->updateKeywordRecord('query');
        $service->updateDirsRecord('root.1');

        $this->assertDatabaseCount('domain_user_search_keys', 0);
        $this->assertDatabaseCount('domain_search_keys', 0);
        $this->assertDatabaseCount('domain_search_dirs', 0);
    }
}
