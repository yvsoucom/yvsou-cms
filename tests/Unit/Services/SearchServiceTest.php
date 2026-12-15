<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SearchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_keyword_search_matches_post_titles_and_content(): void
    {
        $this->insertPost('Needle in title', 'unrelated content', 10);
        $this->insertPost('Different title', 'the needle is in the body', 11);
        $this->insertPost('No match', 'ordinary content', 12);

        $results = (new SearchService())->getpostfromkeys('needle');

        self::assertCount(2, $results);
        self::assertSame(
            ['Needle in title', 'Different title'],
            array_map(static fn ($row): string => $row->post_title, $results->all())
        );
    }

    public function test_my_post_search_is_limited_to_the_authenticated_author(): void
    {
        $author = User::factory()->create();
        $otherAuthor = User::factory()->create();
        $this->insertPost('My needle post', 'content', $author->id);
        $this->insertPost('Other needle post', 'content', $otherAuthor->id);

        Auth::login($author);

        $results = (new SearchService())->getmypostfromkeys('needle');

        self::assertCount(1, $results);
        self::assertSame('My needle post', $results->first()->post_title);
        self::assertSame($author->id, (int) $results->first()->post_author);
    }

    public function test_directory_keyword_search_uses_portable_sql_and_respects_language(): void
    {
        DB::table('domain_trees')->insert([
            ['id' => 81001, 'domain_dict_name' => 'My Test Directory', 'lang' => 1, 'description' => null],
            ['id' => 81002, 'domain_dict_name' => 'My Test Directory', 'lang' => 2, 'description' => null],
            ['id' => 81003, 'domain_dict_name' => 'Another Directory', 'lang' => 1, 'description' => null],
        ]);

        $results = (new SearchService())->getDomainIdsFromDirkey('my test', 1);

        self::assertSame([81001], array_map('intval', $results));
    }

    private function insertPost(string $title, string $content, int $authorId): int
    {
        return (int) DB::table('domain_posts')->insertGetId([
            'post_title' => $title,
            'post_author' => $authorId,
            'revised_author' => null,
            'post_content' => $content,
            'post_date' => '2026-01-02 03:04:05',
            'ip' => '127.0.0.1',
            'md5code' => md5($title . $content),
        ]);
    }
}
