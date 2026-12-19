<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Post;

use App\Models\DomainPost;
use App\Models\DomainManager;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FileRightsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_update_the_selected_permission_nibble(): void
    {
        $owner = User::factory()->create();
        $post = $this->makePost($owner);

        $this->actingAs($owner)
            ->post(route('post.file-rights.update', ['id' => $post->id]), [
                'groupid' => 'root.1',
                'charorder' => 4,
                'mwrite' => 1,
                'mread' => 1,
                'mexecute' => 0,
                'maudit' => 0,
            ])
            ->assertRedirect(route('post.file-rights.show', [
                'groupid' => 'root.1',
                'pid' => $post->id,
            ]))
            ->assertSessionHas('success', 'Rights updated.');

        self::assertSame('00006', $post->fresh()->rights);
    }

    public function test_non_owner_cannot_view_or_change_permission_settings(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $post = $this->makePost($owner);

        $this->actingAs($other)
            ->get(route('post.file-rights.show', [
                'groupid' => 'root.1',
                'pid' => $post->id,
            ]))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('post.file-rights.update', ['id' => $post->id]), [
                'groupid' => 'root.1',
                'charorder' => 4,
                'mwrite' => 1,
            ])
            ->assertForbidden();

        self::assertSame('00000', $post->fresh()->rights);
    }

    public function test_permission_position_must_be_within_the_five_defined_rights_slots(): void
    {
        $owner = User::factory()->create();
        $post = $this->makePost($owner);

        $this->actingAs($owner)
            ->post(route('post.file-rights.update', ['id' => $post->id]), [
                'groupid' => 'root.1',
                'charorder' => 5,
                'mwrite' => 1,
            ])
            ->assertSessionHasErrors('charorder');

        self::assertSame('00000', $post->fresh()->rights);
    }

    public function test_owner_cannot_manage_file_rights_through_a_trashed_domain(): void
    {
        $owner = User::factory()->create();
        $post = $this->makePost($owner);
        DomainManager::query()->where('domainid', 'root.1')->update(['bTrash' => true]);

        $this->actingAs($owner)
            ->get(route('post.file-rights.show', [
                'groupid' => 'root.1',
                'pid' => $post->id,
            ]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('post.file-rights.update', ['id' => $post->id]), [
                'groupid' => 'root.1',
                'charorder' => 4,
                'mwrite' => 1,
            ])
            ->assertNotFound();

        self::assertSame('00000', $post->fresh()->rights);
    }

    public function test_owner_cannot_manage_file_rights_through_an_unrelated_domain(): void
    {
        $owner = User::factory()->create();
        $post = $this->makePost($owner);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.2',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('post.file-rights.show', [
                'groupid' => 'root.2',
                'pid' => $post->id,
            ]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('post.file-rights.update', ['id' => $post->id]), [
                'groupid' => 'root.2',
                'charorder' => 4,
                'mwrite' => 1,
            ])
            ->assertNotFound();

        self::assertSame('00000', $post->fresh()->rights);
    }

    private function makePost(User $owner): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'Rights controller test',
            'post_author' => $owner->id,
            'revised_author' => $owner->id,
            'post_content' => 'Content',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('file-rights'),
            'rights' => '00000',
            'comment_rights' => '00000',
        ]);

        DomainManager::query()->create([
            'userid' => $owner->id,
            'domainid' => 'root.1',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'root.1',
            'lang' => 1,
            'guserid' => $owner->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return $post;
    }
}
