<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Booking;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BookingApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reader_can_request_a_file_with_booking_write_scope(): void
    {
        [$provider, $post] = $this->makePostFixture('booking-api-request.example');
        $requester = $this->makeUser('requester');

        $this->withToken($this->token($requester, ['bookings.write']))
            ->postJson('/api/v1/posts/' . $post->id . '/bookings')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.tmp_file');

        $this->assertDatabaseHas('bookings', [
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);
    }

    public function test_booking_request_requires_the_booking_write_scope(): void
    {
        [, $post] = $this->makePostFixture('booking-api-scope.example');
        $requester = $this->makeUser('scope-requester');

        $this->withToken($this->token($requester, ['posts.read']))
            ->postJson('/api/v1/posts/' . $post->id . '/bookings')
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_author_cannot_request_their_own_file_through_the_api(): void
    {
        [, $post] = $this->makePostFixture('booking-api-own.example');
        $author = User::query()->findOrFail($post->post_author);

        $this->withToken($this->token($author, ['bookings.write']))
            ->postJson('/api/v1/posts/' . $post->id . '/bookings')
            ->assertStatus(409);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_list_contains_only_the_authenticated_users_participating_bookings(): void
    {
        [$provider, $post] = $this->makePostFixture('booking-api-list.example');
        $requester = $this->makeUser('list-requester');
        $outsider = $this->makeUser('list-outsider');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/private.pdf',
        ]);

        $this->withToken($this->token($requester, ['bookings.read']))
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $booking->id)
            ->assertJsonMissingPath('data.data.0.tmp_file');

        $this->withToken($this->token($provider, ['bookings.read']))
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $booking->id);

        $this->withToken($this->token($outsider, ['bookings.read']))
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->withToken($this->token($requester, ['bookings.write']))
            ->getJson('/api/v1/bookings')
            ->assertForbidden();
    }

    public function test_only_post_owner_can_upload_a_file_and_storage_path_is_not_returned(): void
    {
        Storage::fake('local');
        [$provider, $post] = $this->makePostFixture('booking-api-upload.example');
        $requester = $this->makeUser('upload-requester');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->withToken($this->token($requester, ['bookings.write']))
            ->postJson('/api/v1/bookings/' . $booking->id . '/upload', [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/' . $booking->id . '/upload', [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'relay')
            ->assertJsonMissingPath('data.tmp_file');

        self::assertSame('relay', $booking->fresh()->status);
        Storage::disk('local')->assertExists($booking->fresh()->tmp_file);
    }

    public function test_api_download_is_limited_to_booking_participants(): void
    {
        Storage::fake('local');
        [$provider, $post] = $this->makePostFixture('booking-api-download.example');
        $requester = $this->makeUser('download-requester');
        $outsider = $this->makeUser('download-outsider');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/' . '1' . '/private.pdf',
        ]);
        $booking->update(['tmp_file' => 'bookings/' . $booking->id . '/private.pdf']);
        Storage::disk('local')->put($booking->tmp_file, 'private booking file');

        $this->withToken($this->token($outsider, ['bookings.read']))
            ->get('/api/v1/bookings/' . $booking->id . '/download')
            ->assertNotFound();

        $this->withToken($this->token($requester, ['bookings.read']))
            ->get('/api/v1/bookings/' . $booking->id . '/download')
            ->assertOk()
            ->assertDownload('private.pdf');

        $this->withToken($this->token($provider, ['bookings.read']))
            ->get('/api/v1/bookings/' . $booking->id . '/download')
            ->assertOk()
            ->assertDownload('private.pdf');
    }

    public function test_provider_upload_rechecks_the_active_domain_path_before_fulfilling_a_booking(): void
    {
        Storage::fake('local');
        [$provider, $post] = $this->makePostFixture('booking-api-upload-trashed-domain.example');
        $requester = $this->makeUser('trashed-domain-requester');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        DomainManager::query()
            ->where('domainid', 'booking-api-upload-trashed-domain.example')
            ->update(['bTrash' => true]);

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/'.$booking->id.'/upload', [
                'file' => UploadedFile::fake()->create('document.pdf', 16, 'application/pdf'),
            ])
            ->assertNotFound();

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_provider_upload_rechecks_post_publication_state_before_fulfilling_a_booking(): void
    {
        Storage::fake('local');
        [$provider, $post] = $this->makePostFixture('booking-api-upload-trashed-post.example');
        $requester = $this->makeUser('trashed-post-requester');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $post->update(['post_status' => 2]);

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/'.$booking->id.'/upload', [
                'file' => UploadedFile::fake()->create('document.pdf', 16, 'application/pdf'),
            ])
            ->assertNotFound();

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_api_upload_rejects_unsupported_file_types(): void
    {
        Storage::fake('local');
        [$provider, $post] = $this->makePostFixture('booking-api-file-type.example');
        $requester = $this->makeUser('file-type-requester');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/' . $booking->id . '/upload', [
                'file' => UploadedFile::fake()->create('payload.exe', 32, 'application/octet-stream'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/' . $booking->id . '/upload', [
                'file' => UploadedFile::fake()->create('oversized.pdf', 20481, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_requester_can_cancel_a_pending_booking_via_api(): void
    {
        [, $post] = $this->makePostFixture('booking-api-cancel.example');
        $requester = $this->makeUser('cancel-requester');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->withToken($this->token($requester, ['bookings.write']))
            ->patchJson('/api/v1/bookings/' . $booking->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        self::assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_only_post_owner_can_reject_a_pending_booking_via_api(): void
    {
        [$provider, $post] = $this->makePostFixture('booking-api-reject.example');
        $requester = $this->makeUser('reject-requester');
        $outsider = $this->makeUser('reject-outsider');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->withToken($this->token($outsider, ['bookings.write']))
            ->patchJson('/api/v1/bookings/' . $booking->id . '/reject')
            ->assertForbidden();

        $this->withToken($this->token($provider, ['bookings.write']))
            ->patchJson('/api/v1/bookings/' . $booking->id . '/reject')
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        self::assertSame('rejected', $booking->fresh()->status);
    }

    private function makePostFixture(string $domainId, int $status = 0): array
    {
        $provider = $this->makeUser('provider');
        DomainManager::query()->create([
            'userid' => $provider->id,
            'domainid' => $domainId,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'any_user_rights' => 4,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);

        $post = DomainPost::query()->create([
            'post_title' => 'API booking fixture',
            'post_author' => $provider->id,
            'revised_author' => $provider->id,
            'post_content' => 'A file is available by request.',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => $status,
            'ip' => '127.0.0.1',
            'md5code' => md5($domainId),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $domainId,
            'lang' => 1,
            'guserid' => $provider->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return [$provider, $post];
    }

    private function makeUser(string $prefix): User
    {
        return User::query()->create([
            'name' => $prefix . '-' . uniqid(),
            'alias_name' => $prefix . '-alias-' . uniqid(),
            'email' => $prefix . '-' . uniqid() . '@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }

    private function token(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'booking-api-test');
    }
}
