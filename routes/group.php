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


use App\Http\Controllers\Admin\PluginController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Group\GroupController;



// Public


Route::prefix('group')->name('group.')->group(function () {

});



Route::middleware(['auth'])->prefix('group')->name('group.')->group(function () {

    Route::post('/setpublic', [GroupController::class, 'setpublic'])->name('setpublic')->middleware('group.manager');
    Route::post('/setprivate', [GroupController::class, 'setprivate'])->name('setprivate')->middleware('group.manager');

    Route::patch('/{groupid}/joingroup', [GroupController::class, 'joingroup'])->name('joingroup');
    Route::patch('/{groupid}/quitgroup', [GroupController::class, 'quitgroup'])->name('quitgroup');

    Route::patch('/{groupid}/invitegroup', [GroupController::class, 'invitegroup'])->name('invitegroup')->middleware('group.manager');
    Route::patch('/{groupid}/auditcheckgroup', [GroupController::class, 'auditcheckgroup'])->name('auditcheckgroup')->middleware('group.manager');
    Route::patch('/{groupid}/unauditcheckgroup', [GroupController::class, 'unauditcheckgroup'])->name('unauditcheckgroup')->middleware('group.manager');


    Route::get('/groupmessage', [GroupController::class, 'groupmessage'])->name('groupmessage')->middleware('group.manager');

    Route::get('/sendMessage2Users', [GroupController::class, 'sendMessage2Users'])->name('sendMessage2Users')->middleware('group.manager');

    Route::post('/editcastmessage', [GroupController::class, 'editcastmessage'])->name('editcastmessage')->middleware('group.manager');

    Route::get('/editmessage', [GroupController::class, 'editmessage'])->name('editmessage')->middleware('group.manager');


    Route::post('/castmessagestore', [GroupController::class, 'castmessagestore'])->name('castmessagestore')->middleware(['group.manager', 'throttle:10,1']);

    Route::post('/messagestore', [GroupController::class, 'messagestore'])->name('messagestore')->middleware(['group.manager', 'throttle:10,1']);

    Route::get('/approvegroup', [GroupController::class, 'approvegroup'])->name('approvegroup')->middleware('group.manager');

    Route::post('/storeapprove', [GroupController::class, 'storeapprove'])->name('storeapprove')->middleware('group.manager');

});

