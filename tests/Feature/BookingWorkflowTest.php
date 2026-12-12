<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DomainPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(User $provider): DomainPost
    {
        return DomainPost::query()->create([
            'post_title' => 'Private document request',
            'post_author' => $provider->id,
            'revised_author' => $provider->id,
            'post_content' => 'A document is available by request.',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5('booking-test'),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);
    }

    #[Test]
    public function authenticated_reader_can_request_a_file_and_only_post_owner_can_upload_it(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'admin']);
        $post = $this->makePost($provider);

        $this->actingAs($requester)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertCreated()
            ->assertJsonPath('booking.status', 'pending');

        $booking = Booking::query()->firstOrFail();

        $this->actingAs($provider)
            ->post("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('booking.status', 'relay');

        self::assertNotEmpty($booking->fresh()->tmp_file);
        Storage::disk('local')->assertExists($booking->fresh()->tmp_file);
    }

    #[Test]
    public function unrelated_user_cannot_download_a_relayed_booking_file(): void
    {
        Storage::fake('local');
        $provider = User::factory()->create(['role' => 'user']);
        $requester = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'user']);
        $post = $this->makePost($provider);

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
        $requester = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'user']);
        $post = $this->makePost($provider);

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($other)
            ->post("/book/bookings/{$booking->id}/upload", [
                'file' => UploadedFile::fake()->create('document.pdf', 32, 'application/pdf'),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function post_owner_cannot_request_their_own_file(): void
    {
        $owner = User::factory()->create(['role' => 'admin']);
        $post = $this->makePost($owner);

        $this->actingAs($owner)
            ->postJson("/book/posts/{$post->id}/book")
            ->assertStatus(409);

        self::assertDatabaseCount('bookings', 0);
    }
}
