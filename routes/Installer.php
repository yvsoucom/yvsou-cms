<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025  
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */

use App\Http\Controllers\InstallController;

Route::middleware(['web', 'prevent.reinstall'])->prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'welcome']);
    Route::get('/envForm', [InstallController::class, 'envForm'])->name('envForm');
    Route::post('/saveEnv', [InstallController::class, 'saveEnv'])->middleware('throttle:10,1')->name('saveEnv');
    Route::post('/saveAdmin', [InstallController::class, 'saveAdmin'])->middleware('throttle:5,1')->name('saveAdmin');


    Route::get('/migrate-stream', [InstallController::class, 'migrateStream'])->name('migrateStream');
    Route::get('/done', [InstallController::class, 'showCompletion'])->name('done');
    Route::post('/done', [InstallController::class, 'done'])->middleware('throttle:5,1')->name('finalize');
    Route::get('/migrate', [InstallController::class, 'showMigrate'])->name('migrate');
    Route::post('/run-migrate', [InstallController::class, 'runMigrate'])->middleware('throttle:10,1')->name('runMigrate');
    Route::get('/step3', [InstallController::class, 'step3'])->name('step3');

});

Route::middleware(['web', 'prevent.reinstall'])->prefix('install')->name('install.')->group(function () {
    Route::get('websocket', [\App\Http\Controllers\Install\WebSocketController::class, 'show'])
        ->name('websocket');
    Route::post('websocket', [\App\Http\Controllers\Install\WebSocketController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('websocket.store');

    // Example: next step after WebSocket
    Route::get('next-step', function() {
        return view('install.next-step');
    })->name('next.step');
});
