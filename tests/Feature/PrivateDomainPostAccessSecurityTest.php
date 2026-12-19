<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\RightsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PrivateDomainPostAccessSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_visitor_cannot_open_post_from_private_domain_with_public_rights_bits(): void
    {
        [$owner, $post] = $this->createPrivateDomainPost();

        $url = route('post.index', [
            'groupid' => 'private-posts.example',
            'pid' => $post->id,
        ]);

        $this->get($url)->assertRedirect(route('login', ['redirect' => $url]));
    }

    public function test_authenticated_non_member_cannot_open_post_from_private_domain(): void
    {
        [$owner, $post] = $this->createPrivateDomainPost();
        $visitor = User::factory()->create(['role' => 'user']);

        $url = route('post.index', [
            'groupid' => 'private-posts.example',
            'pid' => $post->id,
        ]);

        $this->actingAs($visitor)->get($url)
            ->assertForbidden()
            ->assertSee(route('group.joingroup', [
                'groupid' => 'private-posts.example',
                'redirect' => $url,
            ]), false);
    }

    public function test_post_author_cannot_bypass_a_trashed_domain(): void
    {
        [$owner, $post] = $this->createPrivateDomainPost();
        DomainManager::query()->where('domainid', 'private-posts.example')->update(['bTrash' => true]);

        $this->actingAs($owner)->get(route('post.index', [
            'groupid' => 'private-posts.example',
            'pid' => $post->id,
        ]))->assertForbidden();

        self::assertFalse(app(RightsService::class)->checkFileAccess(
            'private-posts.example',
            (string) $post->id
        ));
    }

    public function test_post_listing_is_not_available_for_a_trashed_domain(): void
    {
        [$owner] = $this->createPrivateDomainPost();
        DomainManager::query()->where('domainid', 'private-posts.example')->update(['bTrash' => true]);

        $this->actingAs($owner)
            ->get(route('post.postview', ['groupid' => 'private-posts.example']))
            ->assertNotFound();
    }

    public function test_admin_cannot_bypass_a_trashed_domain(): void
    {
        [$owner, $post] = $this->createPrivateDomainPost();
        DomainManager::query()->where('domainid', 'private-posts.example')->update(['bTrash' => true]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin);

        self::assertFalse(app(RightsService::class)->checkFileAccess(
            'private-posts.example',
            (string) $post->id
        ));
    }

    public function test_active_member_can_read_private_domain_post_when_post_rights_allow_it(): void
    {
        [$owner, $post] = $this->createPrivateDomainPost();
        $member = User::factory()->create(['role' => 'user']);

        DomainName::query()->create([
            'userid' => $member->id,
            'checked' => 0,
            'domainid' => 'private-posts.example',
            'rights' => false,
            'name4group' => $member->alias_name ?? $member->name,
        ]);

        $this->actingAs($member);

        self::assertTrue(app(RightsService::class)->checkFileAccess(
            'private-posts.example',
            (string) $post->id
        ));
    }

    /**
     * @return array{0: User, 1: DomainPost}
     */
    private function createPrivateDomainPost(): array
    {
        $owner = User::factory()->create(['role' => 'user']);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'private-posts.example',
            'm_type' => 'c',
            'bHide' => true,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $post = DomainPost::query()->create([
            'post_title' => 'Private post',
            'post_author' => $owner->id,
            'revised_author' => $owner->id,
            'post_content' => 'Private content',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5('Private content'),
            'rights' => '44444',
            'comment_rights' => '66666',
            'canzip' => false,
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'private-posts.example',
            'lang' => 1,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return [$owner, $post];
    }
}
