<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Post;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\DomainService;
use App\Services\ApiPostAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BookingController extends Controller
{
    public function requestFile(DomainPost $post, Request $request, ApiPostAccessService $access): JsonResponse
    {
        $requesterId = (int) $request->user()->id;

        abort_unless($access->canRead($post), 404);
        abort_if((int) $post->post_status !== 0, 404);
        abort_if((int) $post->post_author === $requesterId, 409, 'Authors cannot request their own files.');

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requesterId,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Request sent to the post owner.',
            'booking' => $booking->only(['id', 'post_id', 'requester_id', 'status', 'created_at']),
        ], 201);
    }

    public function relayUpload(Request $request, Booking $booking): JsonResponse
    {
        $booking->loadMissing('post');

        abort_unless($this->hasActivePostDomain($booking->post), 404);
        abort_unless((int) $booking->post->post_status === 0, 404);
        abort_unless((int) $request->user()->id === (int) $booking->post->post_author, 403);
        abort_unless($booking->status === 'pending', 409, 'This booking is not awaiting a file.');

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,txt,rtf,png,jpg,jpeg'],
        ]);

        $path = $validated['file']->store('bookings/' . $booking->id, 'local');
        abort_if(!is_string($path) || $path === '', 500, 'The uploaded file could not be stored.');

        try {
            DB::transaction(function () use ($booking, $path): void {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                abort_unless($locked->status === 'pending', 409, 'This booking has already been fulfilled.');

                $locked->update([
                    'status' => 'relay',
                    'tmp_file' => $path,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json([
            'message' => 'File uploaded for the requester.',
            'booking' => $booking->fresh()->only(['id', 'post_id', 'requester_id', 'status', 'created_at']),
        ]);
    }

    public function download(Request $request, Booking $booking): BinaryFileResponse|StreamedResponse
    {
        $booking->loadMissing('post');

        abort_unless($this->hasActivePostDomain($booking->post), 404);
        abort_unless((int) $booking->post->post_status === 0, 404);

        $actorId = (int) $request->user()->id;
        $isRequester = $actorId === (int) $booking->requester_id;
        $isProvider = $actorId === (int) $booking->post->post_author;

        abort_unless($isRequester || $isProvider, 404);
        abort_unless($booking->status === 'relay' && $this->hasSafeBookingFilePath($booking), 404);
        abort_unless(Storage::disk('local')->exists($booking->tmp_file), 404);

        return Storage::disk('local')->download($booking->tmp_file);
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
            && !str_contains($segments[2], '\\\\');
    }

    private function hasActivePostDomain(DomainPost $post): bool
    {
        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        foreach ($groupIds as $groupId) {
            if (app(DomainService::class)->isActiveDomainPath((string) $groupId)) {
                return true;
            }
        }

        return false;
    }
}
