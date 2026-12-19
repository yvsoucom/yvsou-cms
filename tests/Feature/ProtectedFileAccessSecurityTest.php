<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary


declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainUploadAttach;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProtectedFileAccessSecurityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_unregistered_private_file_is_not_downloadable(): void
    {
        $relativePath = 'uploads/security-test/unregistered.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'private');

        try {
            $this->get('/protected/' . $relativePath)->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function a_user_can_download_their_registered_private_file(): void
    {
        $user = User::factory()->create();
        $relativePath = 'uploads/security-test/abc123.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'owned content');

        DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => 'abc123',
            'filedownloadname' => 'document.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($user)
                ->get('/protected/' . $relativePath)
                ->assertOk();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function a_private_file_cannot_borrow_access_from_an_attachment_with_the_same_basename(): void
    {
        $user = User::factory()->create();
        $relativePath = 'uploads/unregistered/abc123.txt';
        $registeredPath = 'uploads/registered/abc123.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'different private content');

        DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => 'abc123',
            'filedownloadname' => 'registered.txt',
            'realfilename' => $registeredPath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($user)
                ->get('/protected/' . $relativePath . '?groupid=0&pid=0')
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function path_traversal_is_rejected_for_protected_file_downloads(): void
    {
        $this->get('/protected/%2E%2E%2F.env')->assertNotFound();
    }
    #[Test]
    public function a_registered_attachment_cannot_borrow_access_from_an_unrelated_post_domain_pair(): void
    {
        $uploader = User::factory()->create();
        $postAuthor = User::factory()->create();
        $relativePath = 'uploads/security-test/unrelated-domain.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'private attachment');

        $post = DomainPost::query()->create([
            'post_title' => 'Post in another domain',
            'post_author' => $postAuthor->id,
            'post_content' => '<p>Post content</p>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainManager::query()->create([
            'userid' => User::factory()->create()->id,
            'domainid' => 'unrelated-domain',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'any_user_rights' => 255,
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'actual-domain',
            'lang' => 1,
            'guserid' => $postAuthor->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'unrelated-domain-file',
            'filedownloadname' => 'private.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($postAuthor)
                ->get('/protected/' . $relativePath . '?groupid=unrelated-domain&pid=' . $post->id)
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function an_attachment_can_be_shared_through_its_active_post_domain_association(): void
    {
        $uploader = User::factory()->create();
        $postAuthor = User::factory()->create();
        $relativePath = 'uploads/security-test/associated-domain.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'shared attachment');

        $post = DomainPost::query()->create([
            'post_title' => 'Post in associated domain',
            'post_author' => $postAuthor->id,
            'post_content' => '<p>Post content</p><a href="protected/' . $relativePath . '">shared file</a>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainManager::query()->create([
            'userid' => $postAuthor->id,
            'domainid' => 'associated-domain',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'associated-domain',
            'lang' => 1,
            'guserid' => $postAuthor->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'associated-domain-file',
            'filedownloadname' => 'shared.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($postAuthor)
                ->get('/protected/' . $relativePath . '?groupid=associated-domain&pid=' . $post->id)
                ->assertOk();

            // The same user may read the post, but that must not grant access
            // to every registered upload merely by supplying this post ID.
            $post->update(['post_content' => '<p>No attachment reference here.</p>']);
            $this->actingAs($postAuthor)
                ->get('/protected/' . $relativePath . '?groupid=associated-domain&pid=' . $post->id)
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function a_file_cannot_be_shared_through_a_trashed_post_domain_association(): void
    {
        $uploader = User::factory()->create();
        $postAuthor = User::factory()->create();
        $relativePath = 'uploads/security-test/trashed-domain.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'trashed association');

        $post = DomainPost::query()->create([
            'post_title' => 'Post with trashed mapping',
            'post_author' => $postAuthor->id,
            'post_content' => '<p>Post content</p>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'trashed-domain',
            'lang' => 1,
            'guserid' => $postAuthor->id,
            'gDate' => now(),
            'isTrash' => true,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'trashed-domain-file',
            'filedownloadname' => 'trashed.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($postAuthor)
                ->get('/protected/' . $relativePath . '?groupid=trashed-domain&pid=' . $post->id)
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function an_uploader_cannot_download_their_attachment_through_a_trashed_domain(): void
    {
        $uploader = User::factory()->create();
        $relativePath = 'uploads/security-test/owner-trashed-domain.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'private attachment');

        $post = DomainPost::query()->create([
            'post_title' => 'Trashed domain post',
            'post_author' => $uploader->id,
            'post_content' => 'Post content',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainManager::query()->create([
            'userid' => $uploader->id,
            'domainid' => 'owner-trashed-domain',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => true,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'owner-trashed-domain',
            'lang' => 1,
            'guserid' => $uploader->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'owner-trashed-domain-file',
            'filedownloadname' => 'private.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($uploader)
                ->get('/protected/' . $relativePath . '?groupid=owner-trashed-domain&pid=' . $post->id)
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function an_uploader_cannot_download_their_attachment_through_a_trashed_post_association(): void
    {
        $uploader = User::factory()->create();
        $relativePath = 'uploads/security-test/owner-trashed-association.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'private attachment');

        $post = DomainPost::query()->create([
            'post_title' => 'Trashed association post',
            'post_author' => $uploader->id,
            'post_content' => 'Post content',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainManager::query()->create([
            'userid' => $uploader->id,
            'domainid' => 'owner-trashed-association',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'owner-trashed-association',
            'lang' => 1,
            'guserid' => $uploader->id,
            'gDate' => now(),
            'isTrash' => true,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'owner-trashed-association-file',
            'filedownloadname' => 'private.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($uploader)
                ->get('/protected/' . $relativePath . '?groupid=owner-trashed-association&pid=' . $post->id)
                ->assertNotFound();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

    #[Test]
    public function an_uploader_cannot_use_an_unrelated_post_context_to_download_an_unreferenced_attachment(): void
    {
        $uploader = User::factory()->create();
        $relativePath = 'uploads/security-test/uploader-unreferenced.txt';
        $absolutePath = storage_path('app/private/' . $relativePath);
        @mkdir(dirname($absolutePath), 0755, true);
        file_put_contents($absolutePath, 'private attachment');

        $post = DomainPost::query()->create([
            'post_title' => 'Post without attachment reference',
            'post_author' => $uploader->id,
            'post_content' => '<p>Nothing attached here.</p>',
            'post_date' => now(),
            'ip' => '127.0.0.1',
            'md5code' => md5('Post content'),
            'post_status' => 0,
        ]);

        DomainManager::query()->create([
            'userid' => $uploader->id,
            'domainid' => 'uploader-unreferenced-domain',
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'cDate' => now(),
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => 'uploader-unreferenced-domain',
            'lang' => 1,
            'guserid' => $uploader->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        DomainUploadAttach::query()->create([
            'userid' => $uploader->id,
            'md5filename' => 'uploader-unreferenced-file',
            'filedownloadname' => 'private.txt',
            'realfilename' => $relativePath,
            'extention' => 'txt',
        ]);

        try {
            $this->actingAs($uploader)
                ->get('/protected/' . $relativePath . '?groupid=uploader-unreferenced-domain&pid=' . $post->id)
                ->assertNotFound();

            // Direct access by the uploader remains available without a
            // post/domain context.
            $this->actingAs($uploader)
                ->get('/protected/' . $relativePath)
                ->assertOk();
        } finally {
            @unlink($absolutePath);
            @rmdir(dirname($absolutePath));
            @rmdir(dirname(dirname($absolutePath)));
        }
    }

}
