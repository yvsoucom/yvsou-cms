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
use App\Services\BookingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class BookingController extends Controller
{
    public function index(Request $request, BookingService $bookings): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $perPage = min(100, max(1, $request->integer('per_page', 20)));

        $items = Booking::query()
            ->with(['post:id,post_title,post_author', 'requester:id,name'])
            ->where(function ($query) use ($userId): void {
                $query->where('requester_id', $userId)
                    ->orWhereHas('post', fn ($posts) => $posts->where('post_author', $userId));
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->through(fn (Booking $booking): array => $bookings->payload($booking));

        return ApiResponse::success($items, 'Bookings fetched');
    }

    public function store(Request $request, DomainPost $post, BookingService $bookings): JsonResponse
    {
        try {
            $booking = $bookings->createRequest($request->user(), $post);

            return ApiResponse::success($bookings->payload($booking), 'Request sent to the post owner', 201);
        } catch (HttpExceptionInterface $exception) {
            return ApiResponse::error($exception->getMessage(), null, $exception->getStatusCode());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to create booking request', null, 500);
        }
    }

    public function upload(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,txt,rtf,png,jpg,jpeg'],
        ]);

        try {
            $updated = $bookings->uploadForProvider($request->user(), $booking, $validated['file']);

            return ApiResponse::success($bookings->payload($updated), 'File uploaded for the requester');
        } catch (HttpExceptionInterface $exception) {
            return ApiResponse::error($exception->getMessage(), null, $exception->getStatusCode());
        } catch (RuntimeException $exception) {
            return ApiResponse::error($exception->getMessage(), null, 409);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to save uploaded booking file', null, 500);
        }
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        try {
            $updated = $bookings->cancelRequest($request->user(), $booking);

            return ApiResponse::success($bookings->payload($updated), 'Booking request cancelled');
        } catch (HttpExceptionInterface $exception) {
            return ApiResponse::error($exception->getMessage(), null, $exception->getStatusCode());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to cancel booking request', null, 500);
        }
    }

    public function reject(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        try {
            $updated = $bookings->rejectRequest($request->user(), $booking);

            return ApiResponse::success($bookings->payload($updated), 'Booking request rejected');
        } catch (HttpExceptionInterface $exception) {
            return ApiResponse::error($exception->getMessage(), null, $exception->getStatusCode());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to reject booking request', null, 500);
        }
    }

    public function download(
        Request $request,
        Booking $booking,
        BookingService $bookings
    ): BinaryFileResponse|StreamedResponse|JsonResponse {
        try {
            $path = $bookings->downloadPathForParticipant($request->user(), $booking);

            return Storage::disk('local')->download($path);
        } catch (HttpExceptionInterface $exception) {
            return ApiResponse::error($exception->getMessage(), null, $exception->getStatusCode());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to download booking file', null, 500);
        }
    }
}
