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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeReadablePost(User $provider, string $domainId = 'booking-api-domain'): DomainPost
    {
        $post = DomainPost::query()->create([
            'post_title' => 'API booking document',
            'post_author' => $provider->id,
            'revised_author' => $provider->id,
            'post_content' => 'A document is available by request.',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5($domainId),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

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

        DomainPostId::query()->create([
            'postid' => $post->id,
            'groupid' => $domainId,
            'lang' => 1,
            'guserid' => $provider->id,
            'gDate' => now(),
            'isTrash' => false,
        ]);

        return $post;
    }

    private function token(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'booking-api-test');
    }

    public function test_reader_can_request_a_readable_file_but_cannot_request_their_own_post(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $requesterToken = $this->token($requester, ['bookings.write']);

        $this->withToken($requesterToken)
            ->postJson('/api/v1/posts/'.$post->id.'/bookings')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.tmp_file');

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/posts/'.$post->id.'/bookings')
            ->assertStatus(409);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_booking_scopes_are_enforced_for_read_and_write_endpoints(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $readOnly = $this->token($requester, ['bookings.read']);
        $writeOnly = $this->token($requester, ['bookings.write']);

        $this->withToken($readOnly)
            ->postJson('/api/v1/posts/'.$post->id.'/bookings')
            ->assertForbidden();

        $this->withToken($writeOnly)
            ->getJson('/api/v1/bookings')
            ->assertForbidden();

        $this->withToken($readOnly)
            ->getJson('/api/v1/bookings')
            ->assertOk();
    }

    public function test_provider_uploads_a_private_file_and_only_booking_participants_can_download_it(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $outsider = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $created = $this->withToken($this->token($requester, ['bookings.write']))
            ->postJson('/api/v1/posts/'.$post->id.'/bookings')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.tmp_file');

        $bookingId = (int) $created->json('data.id');

        $this->withToken($this->token($requester, ['bookings.write']))
            ->postJson('/api/v1/bookings/'.$bookingId.'/upload', [
                'file' => UploadedFile::fake()->create('not-provider.pdf', 16, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->withToken($this->token($provider, ['bookings.write']))
            ->postJson('/api/v1/bookings/'.$bookingId.'/upload', [
                'file' => UploadedFile::fake()->create('provider-file.pdf', 16, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'relay')
            ->assertJsonMissingPath('data.tmp_file');

        $booking = Booking::query()->findOrFail($bookingId);
        self::assertNotEmpty($booking->tmp_file);
        Storage::disk('local')->assertExists($booking->tmp_file);
        $downloadName = basename((string) $booking->tmp_file);

        $this->withToken($this->token($outsider, ['bookings.read']))
            ->get('/api/v1/bookings/'.$bookingId.'/download')
            ->assertNotFound();

        $this->withToken($this->token($requester, ['bookings.read']))
            ->get('/api/v1/bookings/'.$bookingId.'/download')
            ->assertDownload($downloadName);

        $this->withToken($this->token($provider, ['bookings.read']))
            ->get('/api/v1/bookings/'.$bookingId.'/download')
            ->assertDownload($downloadName);
    }

    public function test_booking_list_is_limited_to_the_requester_and_post_owner_and_never_exposes_storage_paths(): void
    {
        $providerA = User::factory()->create(['role' => 'user']);
        $providerB = User::factory()->create(['role' => 'user']);
        $requesterA = User::factory()->create(['role' => 'user']);
        $requesterB = User::factory()->create(['role' => 'user']);
        $postA = $this->makeReadablePost($providerA, 'booking-api-domain-a');
        $postB = $this->makeReadablePost($providerB, 'booking-api-domain-b');

        $ownRequest = Booking::query()->create([
            'post_id' => $postA->id,
            'requester_id' => $requesterA->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/private.pdf',
        ]);
        $providerRequest = Booking::query()->create([
            'post_id' => $postB->id,
            'requester_id' => $requesterB->id,
            'status' => 'pending',
        ]);

        $response = $this->withToken($this->token($requesterA, ['bookings.read']))
            ->getJson('/api/v1/bookings')
            ->assertOk();

        $visibleIds = collect($response->json('data.data'))->pluck('id')->all();
        self::assertSame([$ownRequest->id], $visibleIds);
        self::assertStringNotContainsString('tmp_file', $response->getContent());
        self::assertStringNotContainsString('private.pdf', $response->getContent());

        $providerResponse = $this->withToken($this->token($providerB, ['bookings.read']))
            ->getJson('/api/v1/bookings')
            ->assertOk();
        self::assertSame(
            [$providerRequest->id],
            collect($providerResponse->json('data.data'))->pluck('id')->all()
        );
        self::assertStringNotContainsString('tmp_file', $providerResponse->getContent());
    }

    public function test_booking_upload_rejects_unsupported_and_oversized_files_without_changing_state(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);
        $token = $this->token($provider, ['bookings.write']);

        $this->withToken($token)
            ->postJson('/api/v1/bookings/'.$booking->id.'/upload', [
                'file' => UploadedFile::fake()->create('payload.exe', 16, 'application/octet-stream'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->withToken($token)
            ->postJson('/api/v1/bookings/'.$booking->id.'/upload', [
                'file' => UploadedFile::fake()->create('oversized.pdf', 20481, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }
}
