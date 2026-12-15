<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainUploadAttach;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class FileApiSecurityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_requires_a_valid_file_within_the_twenty_mib_limit(): void
    {
        Storage::fake('local');

        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['files.write'], 'file-writer');

        $this->withToken($token)
            ->postJson('/api/v1/files', [])
            ->assertUnprocessable();

        $this->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->create('payload.exe', 10, 'application/x-msdownload'),
            ])
            ->assertUnprocessable();

        $this->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->create('oversized.txt', 20481, 'text/plain'),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('domain_upload_attachs', 0);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_persists_private_file_metadata_and_lists_only_the_owners_files(): void
    {
        Storage::fake('local');

        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $service = app(ApiTokenService::class);

        $ownerToken = $service->issue($owner, 'user', ['files.read', 'files.write'], 'owner-files');
        $otherToken = $service->issue($otherUser, 'user', ['files.read', 'files.write'], 'other-files');

        $this->withToken($ownerToken)
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->createWithContent('quarterly-report.txt', 'private report contents'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.download_name', 'quarterly-report.txt')
            ->assertJsonPath('data.extension', 'txt');

        $attachment = DomainUploadAttach::query()->where('userid', $owner->id)->firstOrFail();

        self::assertStringStartsWith('api-uploads/'.$owner->id.'/', $attachment->realfilename);
        self::assertSame('quarterly-report.txt', $attachment->filedownloadname);
        self::assertTrue(Storage::disk('local')->exists($attachment->realfilename));

        $ownerList = $this->withToken($ownerToken)
            ->getJson('/api/v1/files')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $attachment->id,
                'download_name' => 'quarterly-report.txt',
                'extension' => 'txt',
            ]);

        self::assertStringNotContainsString($attachment->realfilename, $ownerList->getContent());

        $this->withToken($otherToken)
            ->getJson('/api/v1/files')
            ->assertOk()
            ->assertJsonMissing(['download_name' => 'quarterly-report.txt']);
    }

    public function test_upload_normalizes_windows_path_components_in_untrusted_filenames(): void
    {
        Storage::fake('local');

        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['files.write', 'files.read'], 'filename-safety');

        $this->withToken($token)
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->createWithContent('..\\..\\private-report.txt', 'private report'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.download_name', 'private-report.txt');

        $attachment = DomainUploadAttach::query()->where('userid', $user->id)->firstOrFail();
        self::assertSame('private-report.txt', $attachment->filedownloadname);
        self::assertStringStartsWith('api-uploads/'.$user->id.'/', $attachment->realfilename);

        $this->withToken($token)
            ->get('/api/v1/files/'.$attachment->id)
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=private-report.txt');
    }

    public function test_file_download_is_limited_to_the_owner_or_an_administrator(): void
    {
        Storage::fake('local');

        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $ownerToken = app(ApiTokenService::class)->issue($owner, 'user', ['files.read'], 'owner-reader');
        $otherToken = app(ApiTokenService::class)->issue($otherUser, 'user', ['files.read'], 'other-reader');

        $attachment = $this->createAttachment($owner, 'downloadable.txt', 'private/downloadable.txt');
        Storage::disk('local')->put($attachment->realfilename, 'private file body');

        $this->withToken($ownerToken)
            ->get('/api/v1/files/'.$attachment->id)
            ->assertOk()
            ->assertHeader('content-disposition');

        $this->withToken($otherToken)
            ->getJson('/api/v1/files/'.$attachment->id)
            ->assertForbidden();

        $this->withToken($ownerToken)
            ->getJson('/api/v1/files/999999')
            ->assertNotFound();
    }

    public function test_administrator_can_download_and_delete_another_users_file(): void
    {
        Storage::fake('local');

        $owner = $this->makeUser();
        $admin = User::query()->create([
            'name' => 'file-api-admin-'.uniqid(),
            'alias_name' => 'file-api-admin-alias-'.uniqid(),
            'email' => 'file-api-admin-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'admin',
        ]);
        $adminToken = app(ApiTokenService::class)->issue(
            $admin,
            'user',
            ['files.read', 'files.write'],
            'administrator-file-manager'
        );

        $attachment = $this->createAttachment($owner, 'owner-document.txt', 'api-uploads/'.$owner->id.'/owner-document.txt');
        Storage::disk('local')->put($attachment->realfilename, 'owner private content');

        $this->withToken($adminToken)
            ->get('/api/v1/files/'.$attachment->id)
            ->assertOk()
            ->assertHeader('content-disposition');

        $this->withToken($adminToken)
            ->deleteJson('/api/v1/files/'.$attachment->id)
            ->assertOk()
            ->assertJsonPath('data.id', $attachment->id);

        $this->assertDatabaseMissing('domain_upload_attachs', ['id' => $attachment->id]);
        self::assertFalse(Storage::disk('local')->exists($attachment->realfilename));
    }

    public function test_download_returns_not_found_when_file_metadata_has_no_stored_content(): void
    {
        Storage::fake('local');

        $owner = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($owner, 'user', ['files.read'], 'missing-file-reader');
        $attachment = $this->createAttachment($owner, 'missing.txt', 'api-uploads/'.$owner->id.'/missing.txt');

        $this->withToken($token)
            ->getJson('/api/v1/files/'.$attachment->id)
            ->assertNotFound()
            ->assertJsonPath('message', 'File content not found');

        $this->assertDatabaseHas('domain_upload_attachs', ['id' => $attachment->id]);
    }

    public function test_file_deletion_is_limited_to_the_owner_and_removes_file_content(): void
    {
        Storage::fake('local');

        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $ownerToken = app(ApiTokenService::class)->issue($owner, 'user', ['files.write'], 'owner-writer');
        $otherToken = app(ApiTokenService::class)->issue($otherUser, 'user', ['files.write'], 'other-writer');

        $attachment = $this->createAttachment($owner, 'delete-me.txt', 'api-uploads/'.$owner->id.'/delete-me.txt');
        Storage::disk('local')->put($attachment->realfilename, 'private file body');

        $this->withToken($otherToken)
            ->deleteJson('/api/v1/files/'.$attachment->id)
            ->assertForbidden();

        $this->assertDatabaseHas('domain_upload_attachs', ['id' => $attachment->id]);
        self::assertTrue(Storage::disk('local')->exists($attachment->realfilename));

        $this->withToken($ownerToken)
            ->deleteJson('/api/v1/files/'.$attachment->id)
            ->assertOk()
            ->assertJsonPath('data.id', $attachment->id);

        $this->assertDatabaseMissing('domain_upload_attachs', ['id' => $attachment->id]);
        self::assertFalse(Storage::disk('local')->exists($attachment->realfilename));
    }

    public function test_file_uploads_are_limited_to_five_requests_per_minute_per_token_owner(): void
    {
        Storage::fake('local');

        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['files.write'], 'upload-rate-limit');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withToken($token)
                ->post('/api/v1/files', [
                    'file' => UploadedFile::fake()->createWithContent(
                        'upload-'.$attempt.'.txt',
                        'small test payload'
                    ),
                ])
                ->assertCreated();
        }

        $this->withToken($token)
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->createWithContent('upload-over-limit.txt', 'blocked payload'),
            ])
            ->assertStatus(429);

        $this->assertDatabaseCount('domain_upload_attachs', 5);
    }

    private function createAttachment(User $user, string $downloadName, string $relativePath): DomainUploadAttach
    {
        return DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => md5($relativePath),
            'filedownloadname' => $downloadName,
            'realfilename' => $relativePath,
            'extention' => pathinfo($downloadName, PATHINFO_EXTENSION),
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'file-api-'.uniqid(),
            'alias_name' => 'file-api-alias-'.uniqid(),
            'email' => 'file-api-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
