<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainUploadAttach;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class FileLibrarySecurityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_library_and_upload_processing_require_authentication(): void
    {
        $this->get('/post/file-library')->assertRedirect(route('login'));
        $this->post('/post/processUpload')->assertRedirect(route('login'));
        $this->post('/post/upload')->assertRedirect(route('login'));
    }

    public function test_file_library_lists_only_the_authenticated_users_attachments(): void
    {
        Storage::fake('private');

        $owner = $this->makeUser();
        $other = $this->makeUser();
        $owned = $this->createAttachment($owner, 'owned.txt', 'uploads/owned.txt');
        $foreign = $this->createAttachment($other, 'foreign.txt', 'uploads/foreign.txt');

        Storage::disk('private')->put($owned->realfilename, 'owned');
        Storage::disk('private')->put($foreign->realfilename, 'foreign');

        $response = $this->actingAs($owner)->getJson('/post/file-library')->assertOk();

        $response->assertJsonFragment(['name' => 'owned.txt']);
        $response->assertJsonMissing(['name' => 'foreign.txt']);
        $response->assertJsonFragment(['url' => url('/protected/uploads/owned.txt')]);
        $response->assertJsonMissing(['url' => url('/protected/uploads/foreign.txt')]);
    }

    public function test_process_upload_returns_only_the_authenticated_users_latest_attachment(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->createAttachment($owner, 'first.txt', 'uploads/first.txt');
        $latest = $this->createAttachment($owner, 'latest.txt', 'uploads/latest.txt');
        $this->createAttachment($other, 'foreign-latest.txt', 'uploads/foreign-latest.txt');

        $this->actingAs($owner)
            ->postJson('/post/processUpload')
            ->assertOk()
            ->assertJsonPath('realfilename', $latest->realfilename)
            ->assertJsonPath('filedownloadname', 'latest.txt');
    }

    public function test_web_upload_removes_new_private_file_when_metadata_persistence_fails(): void
    {
        Storage::fake('private');
        $user = $this->makeUser();

        DomainUploadAttach::creating(static function (): void {
            throw new \RuntimeException('simulated metadata failure');
        });

        $this->actingAs($user)
            ->postJson('/post/upload', [
                'file' => UploadedFile::fake()->createWithContent('failed.pdf', "%PDF-1.4\nprivate upload"),
            ])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        self::assertSame([], Storage::disk('private')->allFiles());
        $this->assertDatabaseCount('domain_upload_attachs', 0);
    }

    public function test_duplicate_content_upload_does_not_delete_the_previously_registered_file(): void
    {
        Storage::fake('private');
        $owner = $this->makeUser();
        $content = "%PDF-1.4\nshared private content";
        $hash = md5($content);
        $path = 'uploads/' . now()->format('Y/m') . '/' . $hash . '.pdf';

        Storage::disk('private')->put($path, $content);
        DomainUploadAttach::query()->create([
            'userid' => $owner->id,
            'md5filename' => $hash,
            'filedownloadname' => 'original.txt',
            'realfilename' => $path,
            'extention' => 'txt',
        ]);

        $this->actingAs($owner)
            ->postJson('/post/upload', [
                'file' => UploadedFile::fake()->createWithContent('duplicate.pdf', $content),
            ])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        self::assertTrue(Storage::disk('private')->exists($path));
        self::assertSame($content, Storage::disk('private')->get($path));
        $this->assertDatabaseCount('domain_upload_attachs', 1);
    }

    public function test_api_upload_removes_private_file_when_metadata_persistence_fails(): void
    {
        Storage::fake('local');
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['files.write'], 'failed-file-writer');

        DomainUploadAttach::creating(static function (): void {
            throw new \RuntimeException('simulated API metadata failure');
        });

        $this->withToken($token)
            ->post('/api/v1/files', [
                'file' => UploadedFile::fake()->createWithContent('api-failed.txt', 'private API upload'),
            ])
            ->assertStatus(500)
            ->assertJsonPath('message', 'File metadata could not be saved');

        self::assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('domain_upload_attachs', 0);
    }

    private function createAttachment(User $user, string $name, string $path): DomainUploadAttach
    {
        return DomainUploadAttach::query()->create([
            'userid' => $user->id,
            'md5filename' => md5($path),
            'filedownloadname' => $name,
            'realfilename' => $path,
            'extention' => pathinfo($name, PATHINFO_EXTENSION),
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'file-library-' . uniqid(),
            'alias_name' => 'file-library-alias-' . uniqid(),
            'email' => 'file-library-' . uniqid() . '@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
