<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary


declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainUploadAttach;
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
}
