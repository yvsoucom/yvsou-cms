<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\ApiPostAccessService;
use App\Services\DomainService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class BookingController extends Controller
{
    /**
     * List only bookings in which the authenticated user is a participant.
     * File paths and storage details are never included in API payloads.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $perPage = min(100, max(1, $request->integer('per_page', 20)));

        $bookings = Booking::query()
            ->with(['post:id,post_title,post_author', 'requester:id,name'])
            ->where(function ($query) use ($userId): void {
                $query->where('requester_id', $userId)
                    ->orWhereHas('post', fn ($posts) => $posts->where('post_author', $userId));
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->through(fn (Booking $booking): array => $this->bookingPayload($booking));

        return ApiResponse::success($bookings, 'Bookings fetched');
    }

    public function store(Request $request, DomainPost $post, ApiPostAccessService $access): JsonResponse
    {
        $requesterId = (int) $request->user()->id;

        if (!$access->canRead($post) || (int) $post->post_status !== 0) {
            return ApiResponse::error('Post not found', null, 404);
        }

        if ((int) $post->post_author === $requesterId) {
            return ApiResponse::error('Authors cannot request their own files', null, 409);
        }

        $booking = Booking::query()->create([
            'post_id' => $post->id,
            'requester_id' => $requesterId,
            'status' => 'pending',
        ]);
        $booking->setRelation('post', $post);

        return ApiResponse::success($this->bookingPayload($booking), 'Request sent to the post owner', 201);
    }

    public function upload(Request $request, Booking $booking): JsonResponse
    {
        $booking->loadMissing('post');

        if (!$this->hasActivePostDomain($booking->post) || (int) $booking->post->post_status !== 0) {
            return ApiResponse::error('Booking not found', null, 404);
        }

        if ((int) $request->user()->id !== (int) $booking->post->post_author) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        if ($booking->status !== 'pending') {
            return ApiResponse::error('This booking is not awaiting a file', null, 409);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,txt,rtf,png,jpg,jpeg'],
        ]);

        $path = $validated['file']->store('bookings/' . $booking->id, 'local');
        if (!is_string($path) || $path === '') {
            return ApiResponse::error('The uploaded file could not be stored', null, 500);
        }

        try {
            DB::transaction(function () use ($booking, $path): void {
                $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                if ($locked->status !== 'pending') {
                    throw new \RuntimeException('This booking has already been fulfilled.');
                }

                $locked->update([
                    'status' => 'relay',
                    'tmp_file' => $path,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            if ($exception instanceof \RuntimeException && $exception->getMessage() === 'This booking has already been fulfilled.') {
                return ApiResponse::error($exception->getMessage(), null, 409);
            }
            report($exception);
            return ApiResponse::error('Failed to save uploaded booking file', null, 500);
        }

        return ApiResponse::success($this->bookingPayload($booking->fresh()->load('post')), 'File uploaded for the requester');
    }

    public function download(Request $request, Booking $booking): BinaryFileResponse|StreamedResponse|JsonResponse
    {
        $booking->loadMissing('post');

        if (!$this->hasActivePostDomain($booking->post) || (int) $booking->post->post_status !== 0) {
            return ApiResponse::error('Booking not found', null, 404);
        }

        $actorId = (int) $request->user()->id;
        $isRequester = $actorId === (int) $booking->requester_id;
        $isProvider = $actorId === (int) $booking->post->post_author;

        if (!$isRequester && !$isProvider) {
            return ApiResponse::error('Booking not found', null, 404);
        }

        if ($booking->status !== 'relay' || !$this->hasSafeBookingFilePath($booking)
            || !Storage::disk('local')->exists((string) $booking->tmp_file)) {
            return ApiResponse::error('Booking file not found', null, 404);
        }

        return Storage::disk('local')->download((string) $booking->tmp_file);
    }

    private function bookingPayload(Booking $booking): array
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
