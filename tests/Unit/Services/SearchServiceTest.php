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
use Illuminate\Support\Facades\Log;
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

    public function test_directory_keyword_search_uses_original_titles_only_when_translation_search_has_no_matches(): void
    {
        $canonicalOnlyMatch = (int) DB::table('domain_dicts')->insertGetId([
            'title' => 'Canonical Alpha Directory',
            'lang' => 1,
            'description' => null,
        ]);
        $localizedMatch = (int) DB::table('domain_dicts')->insertGetId([
            'title' => 'Unrelated Original Directory',
            'lang' => 1,
            'description' => null,
        ]);
        $fallbackWithOtherTranslation = (int) DB::table('domain_dicts')->insertGetId([
            'title' => 'Fallback Target Directory',
            'lang' => 1,
            'description' => null,
        ]);

        DB::table('domain_trees')->insert([
            [
                'id' => $canonicalOnlyMatch,
                'domain_dict_name' => 'Different Localized Name',
                'lang' => 1,
                'description' => null,
            ],
            [
                'id' => $localizedMatch,
                'domain_dict_name' => 'Localized Alpha Directory',
                'lang' => 1,
                'description' => null,
            ],
            [
                'id' => $fallbackWithOtherTranslation,
                'domain_dict_name' => 'Another Translation',
                'lang' => 1,
                'description' => null,
            ],
        ]);

        $service = new SearchService();

        // A translated-title hit suppresses canonical-title matches entirely.
        self::assertSame(
            [$localizedMatch],
            $service->getDomainIdsFromDirkey('alpha directory', 1)
        );

        // If translated-title search has no hits, original titles are searched,
        // even when the matching domain has a different translation row.
        self::assertSame(
            [$canonicalOnlyMatch],
            $service->getDomainIdsFromDirkey('canonical alpha', 1)
        );
        self::assertSame(
            [$fallbackWithOtherTranslation],
            $service->getDomainIdsFromDirkey('fallback target', 1)
        );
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

    public function test_my_keyword_search_does_not_log_private_post_data(): void
    {
        $author = User::factory()->create();
        $this->insertPost('Private marker title', 'Private marker body must not be logged', $author->id);
        Auth::login($author);

        Log::spy();

        (new SearchService())->getMyKeywordPosts('Private marker');

        Log::shouldNotHaveReceived('debug');
    }

    public function test_personal_directory_search_omits_trashed_domains(): void
    {
        $owner = User::factory()->create();
        $now = now();

        DB::table('domain_managers')->insert([
            [
                'domainid' => 'root.901',
                'userid' => $owner->id,
                'm_type' => 'c',
                'bTrash' => false,
                'cDate' => $now,
            ],
            [
                'domainid' => 'root.902',
                'userid' => $owner->id,
                'm_type' => 'c',
                'bTrash' => true,
                'cDate' => $now,
            ],
        ]);

        Auth::login($owner);

        $results = (new SearchService())->getMyALLDirs();

        self::assertCount(1, $results);
        self::assertStringContainsString('root.901', $results[0]['url']);
        self::assertStringNotContainsString('root.902', $results[0]['url']);
    }

    public function test_personal_group_search_omits_memberships_in_trashed_domains(): void
    {
        $member = User::factory()->create();
        $now = now();

        DB::table('domain_managers')->insert([
            [
                'domainid' => 'root.903',
                'userid' => 700001,
                'm_type' => 'c',
                'bTrash' => false,
                'cDate' => $now,
            ],
            [
                'domainid' => 'root.904',
                'userid' => 700002,
                'm_type' => 'c',
                'bTrash' => true,
                'cDate' => $now,
            ],
        ]);
        DB::table('domain_names')->insert([
            [
                'userid' => $member->id,
                'checked' => 0,
                'domainid' => 'root.903',
                'rights' => false,
                'name4group' => 'Active group',
            ],
            [
                'userid' => $member->id,
                'checked' => 0,
                'domainid' => 'root.904',
                'rights' => false,
                'name4group' => 'Trashed group',
            ],
        ]);

        Auth::login($member);

        $results = (new SearchService())->getMyALLGroups();

        self::assertCount(1, $results);
        self::assertStringContainsString('root.903', $results[0]['url']);
        self::assertStringNotContainsString('root.904', $results[0]['url']);
    }


    public function test_directory_search_hides_a_child_when_its_registered_parent_is_trashed(): void
    {
        $dictionaryId = DB::table('domain_dicts')->insertGetId([
            'title' => 'Child Search Fixture',
            'lang' => 1,
            'description' => null,
        ]);
        $now = now();

        DB::table('domain_managers')->insert([
            [
                'domainid' => 'root',
                'userid' => 700101,
                'm_type' => 'c',
                'bTrash' => true,
                'cDate' => $now,
            ],
            [
                'domainid' => 'root.' . $dictionaryId,
                'userid' => 700102,
                'm_type' => 'c',
                'bTrash' => false,
                'cDate' => $now,
            ],
        ]);
        DB::table('domain_tree_child_ids')->insert([
            'domainid' => 'root',
            'child_id' => $dictionaryId,
        ]);

        $results = (new SearchService())->getKeywordDirs('Child Search Fixture');

        self::assertSame([], $results);
    }

}
