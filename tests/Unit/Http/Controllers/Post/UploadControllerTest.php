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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class UploadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_upload_is_stored_on_private_disk_and_registered_for_the_user(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('report.pdf', 20, 'application/pdf');

        $response = $this->actingAs($user)
            ->postJson(route('post.upload'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('success', true);

        $path = DomainUploadAttach::query()->firstOrFail()->realfilename;

        Storage::disk('private')->assertExists($path);
        $this->assertDatabaseHas('domain_upload_attachs', [
            'userid' => $user->id,
            'filedownloadname' => 'report.pdf',
            'realfilename' => $path,
            'extention' => 'pdf',
        ]);
        self::assertStringContainsString('/protected/', $response->json('url'));
    }

    public function test_disallowed_upload_types_are_rejected(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('payload.exe', 10, 'application/octet-stream');

        $this->actingAs($user)
            ->postJson(route('post.upload'), ['file' => $file])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('domain_upload_attachs', 0);
    }

    public function test_process_upload_returns_not_found_when_user_has_no_uploads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('post.processUpload'))
            ->assertNotFound()
            ->assertJson(['error' => 'No uploaded file was found.']);
    }

    public function test_process_upload_returns_only_the_current_users_latest_attachment(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        DomainUploadAttach::query()->create([
            'userid' => $other->id,
            'md5filename' => md5('other'),
            'filedownloadname' => 'other.pdf',
            'realfilename' => 'uploads/other.pdf',
            'extention' => 'pdf',
        ]);
        DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => md5('mine'),
            'filedownloadname' => 'mine.pdf',
            'realfilename' => 'uploads/mine.pdf',
            'extention' => 'pdf',
        ]);

        $this->actingAs($user)
            ->postJson(route('post.processUpload'))
            ->assertOk()
            ->assertJson([
                'realfilename' => 'uploads/mine.pdf',
                'filedownloadname' => 'mine.pdf',
                'extention' => 'pdf',
            ]);
    }
}
