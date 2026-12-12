<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

use App\Http\Controllers\Post\BookingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:30,1'])
    ->prefix('book')
    ->name('book.')
    ->group(function (): void {
        Route::post('/posts/{post}/book', [BookingController::class, 'requestFile'])->name('request');
        Route::post('/bookings/{booking}/upload', [BookingController::class, 'relayUpload'])->name('upload');
        Route::get('/bookings/{booking}/download', [BookingController::class, 'download'])->name('download');
    });
