<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\Booking;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class BookingService
{
    public function __construct(
        private readonly ApiPostAccessService $postAccess,
        private readonly DomainService $domains,
    ) {
    }

    public function createRequest(User $requester, DomainPost $post): Booking
    {
        abort_unless($this->postAccess->canRead($post), 404);
        abort_unless((int) $post->post_status === 0, 404);
        abort_if((int) $post->post_author === (int) $requester->id, 409, 'Authors cannot request their own files.');

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requester->id,
            'status' => 'pending',
        ]);
        $booking->setRelation('post', $post);

        return $booking;
    }

    public function uploadForProvider(User $provider, Booking $booking, UploadedFile $file): Booking
    {
        $booking->loadMissing('post');
        $this->assertActiveBookingPost($booking);
        abort_unless((int) $provider->id === (int) $booking->post->post_author, 403);
        abort_unless($booking->status === 'pending', 409, 'This booking is not awaiting a file.');

        $path = $file->store('bookings/' . $booking->id, 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'The uploaded file could not be stored.');

        try {
            DB::transaction(function () use ($booking, $path): void {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                if ($locked->status !== 'pending') {
                    throw new RuntimeException('This booking has already been fulfilled.');
                }

                $locked->update([
                    'status' => 'relay',
                    'tmp_file' => $path,
                ]);
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return $booking->fresh()->load('post');
    }

    public function downloadPathForParticipant(User $actor, Booking $booking): string
    {
        $booking->loadMissing('post');
        $this->assertActiveBookingPost($booking);

        $actorId = (int) $actor->id;
        $isRequester = $actorId === (int) $booking->requester_id;
        $isProvider = $actorId === (int) $booking->post->post_author;
        abort_unless($isRequester || $isProvider, 404);

        abort_unless(
            $booking->status === 'relay'
                && $this->hasSafeBookingFilePath($booking)
                && Storage::disk('local')->exists((string) $booking->tmp_file),
            404
        );

        return (string) $booking->tmp_file;
    }

    public function hasActivePostDomain(DomainPost $post): bool
    {
        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        foreach ($groupIds as $groupId) {
            if ($this->domains->isActiveDomainPath((string) $groupId)) {
                return true;
            }
        }

        return false;
    }

    public function payload(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'post_id' => $booking->post_id,
            'post_title' => $booking->post?->post_title,
            'provider_id' => $booking->post?->post_author,
            'requester_id' => $booking->requester_id,
            'status' => $booking->status,
            'created_at' => $booking->created_at,
            'updated_at' => $booking->updated_at,
        ];
    }

    private function assertActiveBookingPost(Booking $booking): void
    {
        abort_unless($this->hasActivePostDomain($booking->post), 404);
        abort_unless((int) $booking->post->post_status === 0, 404);
    }

    private function hasSafeBookingFilePath(Booking $booking): bool
    {
        if (!is_string($booking->tmp_file) || str_contains($booking->tmp_file, chr(0))) {
            return false;
        }

        $segments = explode('/', $booking->tmp_file);

        return count($segments) === 3
            && $segments[0] === 'bookings'
            && $segments[1] === (string) $booking->id
            && $segments[2] !== ''
            && $segments[2] !== '.'
            && $segments[2] !== '..'
            && !str_contains($segments[2], '\\');
    }
}
