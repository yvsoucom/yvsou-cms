<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Post;

use App\Models\DomainUploadAttach;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FileLibraryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_library_returns_only_the_authenticated_users_attachments(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => md5('my-file'),
            'filedownloadname' => 'my-report.pdf',
            'realfilename' => 'uploads/my-report.pdf',
            'extention' => 'pdf',
        ]);
        DomainUploadAttach::query()->create([
            'userid' => $other->id,
            'md5filename' => md5('other-file'),
            'filedownloadname' => 'other-report.pdf',
            'realfilename' => 'uploads/other-report.pdf',
            'extention' => 'pdf',
        ]);

        $this->actingAs($user)
            ->getJson('/post/file-library')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'name' => 'my-report.pdf',
                'type' => 'pdf',
            ])
            ->assertJsonMissing(['name' => 'other-report.pdf']);
    }

    public function test_file_library_is_not_accessible_to_guests(): void
    {
        $this->getJson('/post/file-library')->assertUnauthorized();
    }
}
