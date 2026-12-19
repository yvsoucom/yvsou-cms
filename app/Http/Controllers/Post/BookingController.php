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
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BookingController extends Controller
{
    public function requestFile(DomainPost $post, Request $request, BookingService $bookings): JsonResponse
    {
        $booking = $bookings->createRequest($request->user(), $post);

        return response()->json([
            'message' => 'Request sent to the post owner.',
            'booking' => $booking->only(['id', 'post_id', 'requester_id', 'status', 'created_at']),
        ], 201);
    }

    public function relayUpload(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,txt,rtf,png,jpg,jpeg'],
        ]);

        $updated = $bookings->uploadForProvider($request->user(), $booking, $validated['file']);

        return response()->json([
            'message' => 'File uploaded for the requester.',
            'booking' => $updated->only(['id', 'post_id', 'requester_id', 'status', 'created_at']),
        ]);
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $updated = $bookings->cancelRequest($request->user(), $booking);

        return response()->json([
            'message' => 'Booking request cancelled.',
            'booking' => $updated->only(['id', 'post_id', 'requester_id', 'status', 'created_at', 'updated_at']),
        ]);
    }

    public function reject(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $updated = $bookings->rejectRequest($request->user(), $booking);

        return response()->json([
            'message' => 'Booking request rejected.',
            'booking' => $updated->only(['id', 'post_id', 'requester_id', 'status', 'created_at', 'updated_at']),
        ]);
    }

    public function download(
        Request $request,
        Booking $booking,
        BookingService $bookings
    ): BinaryFileResponse|StreamedResponse {
        $path = $bookings->downloadPathForParticipant($request->user(), $booking);

        return Storage::disk('local')->download($path);
    }
}
