<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
        private readonly PostAccessService $postAccess,
        private readonly DomainService $domains,
    ) {
    }

    public function createRequest(User $requester, DomainPost $post): Booking
    {
        // Route model binding may have loaded this post before a concurrent
        // trash/unpublish operation. Serialize on the post row and re-read all
        // mutable preconditions before creating the booking.
        return DB::transaction(function () use ($requester, $post): Booking {
            // Match subtree deletion and association writers: lock active
            // domain paths root-to-leaf before locking the post. Otherwise a
            // concurrent domain trash/delete could pass the eligibility
            // snapshot while this request is being created.
            $groupIds = DomainPostId::query()
                ->where('postid', $post->getKey())
                ->where('isTrash', false)
                ->orderBy('groupid')
                ->pluck('groupid')
                ->map(static fn ($groupId): string => (string) $groupId)
                ->all();

            $lockedGroupIds = [];
            foreach ($groupIds as $groupId) {
                try {
                    $this->domains->lockActiveDomainPathForMutation($groupId);
                    $lockedGroupIds[] = $groupId;
                } catch (NotFoundHttpException) {
                    // A stale or concurrently removed path is not eligible.
                }
            }

            abort_unless($lockedGroupIds !== [], 404, 'The post has no active domain association.');

            $lockedPost = app(PostMutationService::class)->lockPost((int) $post->getKey());

            abort_unless((int) $lockedPost->post_status === 0, 404);
            abort_unless($this->hasActivePostDomain($lockedPost), 404);
            abort_unless($this->postAccess->canRead($requester, $lockedPost), 404);
            abort_if(
                (int) $lockedPost->post_author === (int) $requester->id,
                409,
                'Authors cannot request their own files.'
            );

            // The post row is the serialization point for all booking
            // submissions for this post. Check the requester's latest
            // history while holding it so concurrent submissions cannot
            // create duplicate active requests.
            $previous = Booking::query()
                ->where('post_id', $lockedPost->id)
                ->where('requester_id', $requester->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($previous !== null) {
                if (in_array($previous->status, ['pending', 'relay'], true)) {
                    abort(409, 'You already have an active request for this post.');
                }

                if ($previous->status === 'rejected') {
                    $retryAt = $previous->updated_at?->copy()->addDays(7);
                    abort_if(
                        $retryAt === null || now()->lt($retryAt),
                        409,
                        'You may submit another request 7 days after the rejection.'
                    );
                } elseif ($previous->status !== 'cancelled') {
                    // Unknown or other terminal states are not silently
                    // treated as eligible for another request.
                    abort(409, 'A previous request for this post prevents a new request.');
                }
            }

            $booking = Booking::query()->create([
                'post_id' => $lockedPost->id,
                'requester_id' => $requester->id,
                'status' => 'pending',
            ]);
            $booking->setRelation('post', $lockedPost);

            return $booking;
        }, 3);
    }

    /**
     * Cancel a pending request. Only its requester may cancel it.
     * The post-first lock order matches upload and request creation.
     */
    public function cancelRequest(User $requester, Booking $booking): Booking
    {
        return DB::transaction(function () use ($requester, $booking): Booking {
            $post = app(PostMutationService::class)->lockPost((int) $booking->post_id);
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            abort_unless((int) $lockedBooking->post_id === (int) $post->id, 404);
            abort_unless((int) $lockedBooking->requester_id === (int) $requester->id, 403);
            abort_unless($lockedBooking->status === 'pending', 409, 'Only pending requests can be cancelled.');

            $lockedBooking->update(['status' => 'cancelled']);
            $lockedBooking->setRelation('post', $post);

            return $lockedBooking;
        }, 3);
    }

    /**
     * Reject a pending request. Only the current post owner may reject it.
     */
    public function rejectRequest(User $provider, Booking $booking): Booking
    {
        return DB::transaction(function () use ($provider, $booking): Booking {
            $post = app(PostMutationService::class)->lockPost((int) $booking->post_id);
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            abort_unless((int) $lockedBooking->post_id === (int) $post->id, 404);
            abort_unless((int) $post->post_author === (int) $provider->id, 403);
            abort_unless($lockedBooking->status === 'pending', 409, 'Only pending requests can be rejected.');

            $lockedBooking->update(['status' => 'rejected']);
            $lockedBooking->setRelation('post', $post);

            return $lockedBooking;
        }, 3);
    }

    public function uploadForProvider(User $provider, Booking $booking, UploadedFile $file): Booking
    {
        $bookingId = (int) $booking->id;
        $postId = (int) $booking->post_id;

        // Reject non-providers before consuming upload bandwidth or writing
        // temporary data. This is only an early guard; ownership is checked
        // again against the locked post inside the transaction below.
        $currentOwnerId = DomainPost::query()->whereKey($postId)->value('post_author');
        abort_unless(
            $currentOwnerId !== null && (int) $currentOwnerId === (int) $provider->id,
            403
        );

        // Stage the file outside the database transaction. The transaction
        // below rechecks every mutable precondition under the same locks used
        // by post/domain deletion; failures compensate by removing this file.
        $path = $file->store('bookings/' . $bookingId, 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'The uploaded file could not be stored.');

        try {
            return DB::transaction(function () use ($provider, $bookingId, $postId, $path): Booking {
                $groupIds = DomainPostId::query()
                    ->where('postid', $postId)
                    ->where('isTrash', false)
                    ->orderBy('groupid')
                    ->pluck('groupid')
                    ->map(static fn ($groupId): string => (string) $groupId)
                    ->all();

                $lockedGroupIds = [];
                foreach ($groupIds as $groupId) {
                    try {
                        // Domain deletion and post writers acquire paths
                        // root-to-leaf before post and association rows.
                        $this->domains->lockActiveDomainPathForMutation($groupId);
                        $lockedGroupIds[] = $groupId;
                    } catch (NotFoundHttpException) {
                        // This association became inactive while the upload
                        // was waiting. Other active associations may remain.
                    }
                }

                abort_unless($lockedGroupIds !== [], 404, 'The post has no active domain association.');

                $post = app(PostMutationService::class)->lockPost($postId);
                abort_unless((int) $post->post_status === 0, 404, 'The post is no longer published.');
                abort_unless((int) $provider->id === (int) $post->post_author, 403);

                $associations = DomainPostId::query()
                    ->where('postid', $postId)
                    ->where('isTrash', false)
                    ->whereIn('groupid', $lockedGroupIds)
                    ->orderBy('groupid')
                    ->lockForUpdate()
                    ->get(['groupid']);

                $hasActiveAssociation = $associations->contains(
                    fn (DomainPostId $association): bool => $this->domains->isActiveDomainPath((string) $association->groupid)
                );
                abort_unless($hasActiveAssociation, 404, 'The post has no active domain association.');

                $lockedBooking = Booking::query()
                    ->whereKey($bookingId)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless((int) $lockedBooking->post_id === $postId, 404);
                abort_unless($lockedBooking->status === 'pending', 409, 'This booking is not awaiting a file.');

                $lockedBooking->update(['status' => 'relay', 'tmp_file' => $path]);
                $lockedBooking->setRelation('post', $post);

                return $lockedBooking;
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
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
        $groupIds = DomainPostId::query()->where('postid', $post->id)->where('isTrash', false)->pluck('groupid');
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
