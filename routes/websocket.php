<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

use App\Http\Controllers\Websocket\ExternalApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin', 'throttle:10,1'])
    ->prefix('websocket')
    ->name('websocket.')
    ->group(function (): void {
        Route::post('/remotecall', [ExternalApiController::class, 'remoteCall'])->name('remote-call');
    });
