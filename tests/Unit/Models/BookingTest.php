<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Booking;
use App\Models\DomainPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_persists_a_booking_and_resolves_its_post_and_requester(): void
    {
        $provider = User::factory()->create();
        $requester = User::factory()->create();
        $post = DomainPost::query()->create([
            'post_title' => 'Booking model relationship',
            'post_author' => $provider->id,
            'revised_author' => $provider->id,
            'post_content' => 'Content',
            'post_date' => now(),
            'updated_at' => now(),
            'post_status' => 0,
            'ip' => '127.0.0.1',
            'md5code' => md5('booking-model'),
            'rights' => '44444',
            'comment_rights' => '66666',
        ]);

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);

        self::assertSame($post->id, $booking->post->id);
        self::assertSame($requester->id, $booking->requester->id);
        self::assertSame('pending', $booking->fresh()->status);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'post_id' => $post->id,
            'requester_id' => $requester->id,
        ]);
    }

    public function test_it_allows_only_declared_booking_fields_to_be_mass_assigned(): void
    {
        $booking = new Booking([
            'post_id' => 10,
            'requester_id' => 20,
            'status' => 'relay',
            'tmp_file' => 'bookings/10/file.pdf',
            'unexpected' => 'must not be persisted',
        ]);

        self::assertSame([
            'post_id' => 10,
            'requester_id' => 20,
            'status' => 'relay',
            'tmp_file' => 'bookings/10/file.pdf',
        ], $booking->getAttributes());
        self::assertArrayNotHasKey('unexpected', $booking->getAttributes());
    }
}
