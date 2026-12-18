<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DomainManager;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(User $provider, int $status = 0): DomainPost
    {
        return DomainPost::query()->create([
            'post_title' => 'Private document request',
            'post_author' => $provider->id,
            'revised_author' => $provider->id,
            'post_content' => 'A document is available by request.',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => $status,
            'ip' => '127.0.0.1',
            'md5code' => md5('booking-test'),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);
    }

    private function makeReadablePost(User $provider, string $domainId = 'booking-public.example', bool $private = false, int $status = 0): DomainPost
    {
        $post = $this->makePost($provider, $status);

        DomainManager::query()->create([
            'userid' => $provider->id,
            'domainid' => $domainId,
            'm_type' => 'c',
            'bHide' => $private,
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

    #[Test]
    public function ordinary_reader_can_request_a_readable_file_and_post_owner_can_upload_it(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $this->actingAs($requester)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertCreated()
            ->assertJsonPath('booking.status', 'pending')
            ->assertJsonMissingPath('booking.tmp_file');

        $booking = Booking::query()->firstOrFail();

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('booking.status', 'relay')
            ->assertJsonMissingPath('booking.tmp_file');

        self::assertNotEmpty($booking->fresh()->tmp_file);
        Storage::disk('local')->assertExists($booking->fresh()->tmp_file);
    }

    #[Test]
    public function guest_cannot_request_a_file(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $this->postJson("/book/posts/{$post->id}/book")->assertUnauthorized();

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function ordinary_user_cannot_request_a_file_from_a_private_domain_without_membership(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $reader = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-private.example', true);

        $this->actingAs($reader)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertNotFound();

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function ordinary_user_cannot_request_a_file_from_a_trashed_domain(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $reader = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-trashed-domain.example');

        DomainManager::query()
            ->where('domainid', 'booking-trashed-domain.example')
            ->update(['bTrash' => true]);

        $this->actingAs($reader)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertNotFound();

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function ordinary_user_cannot_request_a_file_through_a_trashed_post_association(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $reader = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-trashed-association.example');

        DomainPostId::query()
            ->where('postid', $post->id)
            ->update(['isTrash' => true]);

        $this->actingAs($reader)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertNotFound();

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function ordinary_user_cannot_request_a_file_from_an_unpublished_post(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $reader = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-unpublished.example', false, 1);

        $this->actingAs($reader)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertNotFound();

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function requester_and_provider_can_download_a_relayed_booking_file(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/document.pdf',
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'private document');

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertDownload('document.pdf');

        $this->actingAs($provider)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertDownload('document.pdf');
    }

    #[Test]
    public function pending_booking_cannot_be_downloaded(): void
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

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function download_rejects_a_file_path_outside_the_booking_directory(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/another-booking/secret.pdf',
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'private document');

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function download_returns_not_found_when_the_relay_file_is_missing(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/missing.pdf',
        ]);

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function upload_rejects_unsupported_file_types_and_oversized_files(): void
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

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('payload.exe', 32, 'application/octet-stream'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('oversized.pdf', 20481, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function uploaded_file_is_removed_when_booking_state_persistence_fails(): void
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

        Booking::updating(function (Booking $updatingBooking) use ($booking): void {
            if ($updatingBooking->is($booking)) {
                throw new RuntimeException('Simulated booking persistence failure.');
            }
        });

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertServerError();

        self::assertSame('pending', $booking->fresh()->status);
        self::assertNull($booking->fresh()->tmp_file);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function fulfilled_booking_cannot_be_uploaded_again(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/existing.pdf',
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'existing');

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('replacement.pdf', 32, 'application/pdf'),
            ])
            ->assertStatus(409);

        self::assertSame('relay', $booking->fresh()->status);
        self::assertSame('bookings/1/existing.pdf', $booking->fresh()->tmp_file);
        self::assertSame(['bookings/1/existing.pdf'], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function requester_cannot_upload_a_file_to_their_own_booking(): void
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

        $this->actingAs($requester)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertForbidden();

        self::assertSame('pending', $booking->fresh()->status);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function unrelated_user_cannot_download_a_relayed_booking_file(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/document.pdf',
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'private document');

        $this->actingAs($other)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function non_owner_cannot_upload_to_another_users_booking(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($other)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertForbidden();

        self::assertSame('pending', $booking->fresh()->status);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function booking_upload_and_download_are_blocked_after_the_post_domain_is_trashed(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-lifecycle.example');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        DomainManager::query()->where('domainid', 'booking-lifecycle.example')->update(['bTrash' => true]);

        $this->actingAs($provider)
            ->postJson("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertNotFound();

        $booking->update([
            'status' => 'relay',
            'tmp_file' => "bookings/{$booking->id}/document.pdf",
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'private document');

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();

        self::assertSame(["bookings/{$booking->id}/document.pdf"], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function booking_download_is_blocked_when_every_post_domain_association_is_trashed(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider, 'booking-association-lifecycle.example');
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => 'bookings/1/document.pdf',
        ]);
        Storage::disk('local')->put($booking->tmp_file, 'private document');
        DomainPostId::query()->where('postid', $post->id)->update(['isTrash' => true]);

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function download_rejects_path_traversal_inside_the_booking_directory_prefix(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
            'tmp_file' => null,
        ]);

        // Flysystem may normalize ".." segments. A string-prefix check alone
        // must not let a booking path escape its own storage directory.
        Storage::disk('local')->put('bookings/outside.pdf', 'outside booking data');
        $booking->update(['tmp_file' => "bookings/{$booking->id}/../outside.pdf"]);

        $this->actingAs($requester)
            ->get("/book/bookings/{$booking->id}/download")
            ->assertNotFound();
    }

    #[Test]
    public function post_owner_cannot_request_their_own_file(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        // The booking request must first pass the active-domain visibility
        // gate before the controller can return the own-post conflict response.
        $post = $this->makeReadablePost($owner);

        $this->actingAs($owner)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertStatus(409);

        self::assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function booking_request_rechecks_a_stale_route_bound_post_after_it_is_unpublished(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $staleRouteBoundPost = $post->replicate();
        $staleRouteBoundPost->setAttribute($post->getKeyName(), $post->getKey());

        DomainPost::query()->whereKey($post->id)->update(['post_status' => 2]);

        try {
            app(BookingService::class)->createRequest($requester, $staleRouteBoundPost);
            self::fail('A booking must not be created from a stale published-post snapshot.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }

        self::assertDatabaseCount('bookings', 0);
    }


    #[Test]
    public function requester_cannot_submit_a_second_request_while_the_previous_one_is_pending(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);

        app(BookingService::class)->createRequest($requester, $post);

        try {
            app(BookingService::class)->createRequest($requester, $post);
            self::fail('A requester must not have two active requests for the same post.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        self::assertDatabaseCount('bookings', 1);
    }

    #[Test]
    public function requester_may_submit_again_immediately_after_cancellation(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $first = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'cancelled',
        ]);

        $second = app(BookingService::class)->createRequest($requester, $post);

        self::assertNotSame((int) $first->id, (int) $second->id);
        self::assertSame((int) $requester->id, (int) $second->requester_id);
        self::assertSame('pending', $second->status);
        self::assertDatabaseCount('bookings', 2);
    }

    #[Test]
    public function requester_must_wait_seven_days_after_rejection_before_reapplying(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $rejectedAt = now()->subDays(6);
        Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'rejected',
            'created_at' => $rejectedAt,
            'updated_at' => $rejectedAt,
        ]);

        try {
            app(BookingService::class)->createRequest($requester, $post);
            self::fail('A rejected requester must wait seven days before reapplying.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        self::assertDatabaseCount('bookings', 1);
    }

    #[Test]
    public function requester_may_reapply_after_seven_days_from_rejection(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $first = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'rejected',
        ]);

        // Update the persisted timestamp directly: Eloquent's automatic
        // timestamp handling can replace an explicitly supplied updated_at
        // during model creation, making the seven-day boundary test invalid.
        Booking::query()->whereKey($first->id)->update([
            'updated_at' => now()->subDays(7),
        ]);

        $second = app(BookingService::class)->createRequest($requester, $post);

        self::assertNotSame((int) $first->id, (int) $second->id);
        self::assertSame((int) $requester->id, (int) $second->requester_id);
        self::assertSame('pending', $second->status);
        self::assertDatabaseCount('bookings', 2);
    }

    #[Test]
    public function requester_can_cancel_their_pending_booking_and_reapply(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $first = app(BookingService::class)->createRequest($requester, $post);

        $this->actingAs($requester)
            ->patchJson("/book/bookings/{$first->id}/cancel")
            ->assertOk()
            ->assertJsonPath('booking.status', 'cancelled');

        $second = app(BookingService::class)->createRequest($requester, $post);
        self::assertNotSame((int) $first->id, (int) $second->id);
        self::assertSame((int) $requester->id, (int) $second->requester_id);
        self::assertSame('pending', $second->status);
    }

    #[Test]
    public function only_the_requester_can_cancel_a_booking(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $outsider = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = app(BookingService::class)->createRequest($requester, $post);

        $this->actingAs($outsider)
            ->patchJson("/book/bookings/{$booking->id}/cancel")
            ->assertForbidden();

        self::assertSame('pending', $booking->fresh()->status);
    }

    #[Test]
    public function post_owner_can_reject_a_pending_booking_and_reapplication_is_delayed(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = app(BookingService::class)->createRequest($requester, $post);

        $this->actingAs($provider)
            ->patchJson("/book/bookings/{$booking->id}/reject")
            ->assertOk()
            ->assertJsonPath('booking.status', 'rejected');

        try {
            app(BookingService::class)->createRequest($requester, $post);
            self::fail('Reapplication must be blocked during the rejection cooldown.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
    }

    #[Test]
    public function only_the_post_owner_can_reject_a_booking(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $outsider = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = app(BookingService::class)->createRequest($requester, $post);

        $this->actingAs($outsider)
            ->patchJson("/book/bookings/{$booking->id}/reject")
            ->assertForbidden();

        self::assertSame('pending', $booking->fresh()->status);
    }

    #[Test]
    public function a_relayed_booking_cannot_be_cancelled_or_rejected(): void
    {
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'user']);
        $post = $this->makeReadablePost($provider);
        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'relay',
        ]);

        $this->actingAs($requester)->patchJson("/book/bookings/{$booking->id}/cancel")->assertStatus(409);
        $this->actingAs($provider)->patchJson("/book/bookings/{$booking->id}/reject")->assertStatus(409);
        self::assertSame('relay', $booking->fresh()->status);
    }

}
