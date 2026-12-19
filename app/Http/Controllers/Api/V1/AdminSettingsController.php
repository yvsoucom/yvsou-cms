<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MailSettingsService;
use App\Services\CustomPageSettingsService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminSettingsController extends Controller
{
    public function mail(Request $request, MailSettingsService $settings): JsonResponse
    {
        if (!($request->user() instanceof User) || !$request->user()->isAdmin()) {
            return ApiResponse::error('Administrator role required', null, 403);
        }

        return ApiResponse::success($settings->read(), 'Mail settings fetched');
    }

    public function updateMail(Request $request, MailSettingsService $settings): JsonResponse
    {
        if (!$request->user() instanceof User || !$request->user()->isAdmin()) {
            return ApiResponse::error('Administrator role required', null, 403);
        }

        $validated = $request->validate([
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:tls,ssl'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:4096'],
            'from_address' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ]);

        return ApiResponse::success(
            $settings->update($validated),
            'Mail settings updated'
        );
    }
    public function pages(Request $request, CustomPageSettingsService $settings): JsonResponse
    {
        if (!$request->user() instanceof User || !$request->user()->isAdmin()) {
            return ApiResponse::error('Administrator role required', null, 403);
        }

        return ApiResponse::success($settings->read(), 'Custom page settings fetched');
    }

    public function updatePages(Request $request, CustomPageSettingsService $settings): JsonResponse
    {
        if (!$request->user() instanceof User || !$request->user()->isAdmin()) {
            return ApiResponse::error('Administrator role required', null, 403);
        }

        $validated = $request->validate([
            'about' => ['required', 'string', 'max:50000'],
            'contact' => ['required', 'string', 'max:50000'],
            'terms' => ['required', 'string', 'max:50000'],
            'privacy' => ['required', 'string', 'max:50000'],
        ]);

        return ApiResponse::success(
            $settings->update($validated),
            'Custom page settings updated'
        );
    }

}
