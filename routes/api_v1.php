<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);
use App\Http\Controllers\Api\V1\ApiTokenController;
use App\Http\Controllers\Api\V1\PluginDelegationController;
use App\Http\Controllers\Api\V1\PluginDelegationSessionController;
use App\Http\Controllers\Api\V1\PluginRegistrationController;
use App\Http\Controllers\Api\V1\PluginStartController;
use App\Http\Controllers\Api\V1\PluginCredentialController;
use App\Http\Controllers\Api\V1\AdminSettingsController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\ApiUsageController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\CurrentUserPermissionsController;
use App\Http\Controllers\Api\V1\DomainMembershipController;
use App\Http\Controllers\Api\V1\DomainPermissionController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\DomainController;
use App\Http\Controllers\Api\V1\DemoTaskController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Middleware\ApiRequestAuditMiddleware;
use App\Http\Middleware\EnsureDemoTasksTable;
use Illuminate\Support\Facades\Route;

Route::middleware([ApiRequestAuditMiddleware::class])->prefix('v1')->group(function (): void {
    Route::post('/plugins/registrations',[PluginRegistrationController::class,'register'])->middleware('throttle:10,1');
    Route::get('/plugins/registrations/{id}/status',[PluginRegistrationController::class,'poll'])->middleware('throttle:60,1');
    Route::post('/plugins/runtime-metadata',[PluginRegistrationController::class,'updateMetadata'])->middleware('throttle:30,1');
    Route::post('/plugins/credentials',[PluginCredentialController::class,'issue'])->middleware(['plugin.signature','throttle:30,1']);
    Route::middleware(['plugin.signature','plugin.bearer'])->prefix('plugins/core')->group(function (): void {
        Route::get('/identity',function (\Illuminate\Http\Request $request) {
            $identity=$request->attributes->get('plugin_identity');
            return response()->json(['success'=>true,'registration_id'=>$identity['registration_id'],'key_id'=>$identity['key_id'],'scopes'=>$identity['scopes']]);
        })->middleware('plugin.scope:identity.read');
        Route::get('/posts',[PostController::class,'index'])->middleware('plugin.scope:posts.read');
        Route::get('/posts/{id}',[PostController::class,'show'])->whereNumber('id')->middleware('plugin.scope:posts.read');
    });
    Route::post('/plugins/{plugin}/introspect',[PluginDelegationController::class,'introspect'])->where('plugin','[a-z][a-z0-9_-]{1,63}')->middleware(['plugin.signature','throttle:60,1']);
    Route::get('/plugins/start/menu',[PluginStartController::class,'menu'])->middleware(ApiTokenMiddleware::class);
    Route::post('/plugins/{plugin}/actions/{action}',[PluginStartController::class,'execute'])->where('plugin','[a-z][a-z0-9_-]{1,63}')->where('action','[a-z][a-z0-9_-]{0,63}')->middleware(ApiTokenMiddleware::class);
    Route::post('/plugins/{plugin}/delegation-sessions/token',[PluginDelegationSessionController::class,'issueToken'])->where('plugin','[a-z][a-z0-9_-]{1,63}')->middleware(['plugin.signature','throttle:120,1']);
    Route::get('/openapi.yaml',function () {
        $document=base_path('docs/api/openapi.yaml'); abort_unless(is_file($document)&&is_readable($document),404);
        return response(file_get_contents($document),200,['Content-Type'=>'application/vnd.oai.openapi; charset=UTF-8','Cache-Control'=>'public, max-age=300']);
    });
    Route::get('/posts',[PostController::class,'index'])->middleware('optional-api:posts.read');
    Route::get('/posts/{id}',[PostController::class,'show'])->whereNumber('id')->middleware('optional-api:posts.read');
    Route::get('/comments',[CommentController::class,'index'])->middleware('optional-api:comments.read');
    Route::get('/comments/{id}',[CommentController::class,'show'])->whereNumber('id')->middleware('optional-api:comments.read');
    Route::get('/domains',[DomainController::class,'index'])->middleware('optional-api:domains.read');
    Route::get('/domains/{id}',[DomainController::class,'show'])->where('id','(?:[0-9]+\.)*[0-9]+')->middleware('optional-api:domains.read');
    Route::get('/demo/tasks',[DemoTaskController::class,'index'])->middleware([EnsureDemoTasksTable::class,'optional-api:demo.tasks.read']);
    Route::get('/demo/tasks/{id}',[DemoTaskController::class,'show'])->whereNumber('id')->middleware([EnsureDemoTasksTable::class,'optional-api:demo.tasks.read']);
    Route::get('/search',[SearchController::class,'index'])->middleware('optional-api:search.read');
    Route::post('/auth/register',[UserController::class,'register'])->middleware('throttle:5,1');
    Route::post('/auth/login',[UserController::class,'login'])->middleware('throttle:10,1');
    Route::middleware([ApiTokenMiddleware::class])->group(function (): void {
        Route::get('/auth/me',[UserController::class,'me']);
        Route::get('/auth/permissions',[CurrentUserPermissionsController::class,'show']);
        Route::post('/auth/logout',[UserController::class,'logout']);
        Route::middleware(['scope:settings.manage'])->group(function (): void {
            Route::get('/admin/plugin-registrations',[PluginRegistrationController::class,'index']);
            Route::post('/admin/plugin-registrations/{id}/approve',[PluginRegistrationController::class,'approve'])->whereUuid('id');
            Route::post('/admin/plugin-registrations/{id}/enable',[PluginRegistrationController::class,'enable'])->whereUuid('id');
            Route::post('/admin/plugin-registrations/{id}/disable',[PluginRegistrationController::class,'disable'])->whereUuid('id');
            Route::post('/admin/plugin-registrations/{id}/revoke',[PluginRegistrationController::class,'revoke'])->whereUuid('id');
        });
        Route::middleware(['scope:settings.manage'])->group(function (): void {
            Route::get('/admin/settings/mail',[AdminSettingsController::class,'mail']);
            Route::put('/admin/settings/mail',[AdminSettingsController::class,'updateMail']);
            Route::get('/admin/settings/pages',[AdminSettingsController::class,'pages']);
            Route::put('/admin/settings/pages',[AdminSettingsController::class,'updatePages']);
        });
        Route::middleware(['scope:tokens.manage'])->group(function (): void {
            Route::get('/tokens',[ApiTokenController::class,'index']);
            Route::post('/tokens',[ApiTokenController::class,'store']);
            Route::delete('/tokens/{id}',[ApiTokenController::class,'destroy'])->whereNumber('id');
            Route::get('/admin/api-usage',[ApiUsageController::class,'index']);
        });
        Route::middleware(['scope:posts.write'])->group(function (): void {
            Route::patch('/posts/{id}/restore',[PostController::class,'restore'])->whereNumber('id');
            Route::delete('/posts/{id}/associations/{groupid}',[PostController::class,'permanentlyDestroyAssociation'])->whereNumber('id');
            Route::apiResource('posts',PostController::class)->except(['index','show']);
        });
        Route::middleware(['scope:comments.write'])->group(function (): void {
            Route::get('/comments/moderation',[CommentController::class,'moderationIndex']);
            Route::patch('/comments/{id}/approve',[CommentController::class,'approve'])->whereNumber('id');
            Route::patch('/comments/{id}/reject',[CommentController::class,'reject'])->whereNumber('id');
            Route::apiResource('comments',CommentController::class)->except(['index','show']);
        });
        Route::middleware(['scope:domains.write'])->group(function (): void {
            Route::get('/domains/trash',[DomainController::class,'trashIndex']);
            Route::post('/domains',[DomainController::class,'store']);
            Route::post('/domains/{id}/restore',[DomainController::class,'restore'])->where('id','(?:[0-9]+\.)*[0-9]+');
            Route::delete('/domains/{id}/permanent',[DomainController::class,'permanentlyDestroy'])->where('id','(?:[0-9]+\.)*[0-9]+');
            Route::match(['put','patch'],'/domains/{id}',[DomainController::class,'update'])->where('id','(?:[0-9]+\.)*[0-9]+');
            Route::delete('/domains/{id}',[DomainController::class,'destroy'])->where('id','(?:[0-9]+\.)*[0-9]+');
        });
        Route::middleware(['scope:domains.permissions'])->group(function (): void {
            Route::get('/domains/{domainId}/grants',[DomainPermissionController::class,'index'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::post('/domains/{domainId}/grants',[DomainPermissionController::class,'store'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::delete('/domains/{domainId}/grants/{type}/{grantId}',[DomainPermissionController::class,'destroy'])->whereNumber('grantId')->where('domainId','(?:[0-9]+\.)*[0-9]+');
        });
        Route::middleware(['scope:domains.members'])->group(function (): void {
            Route::get('/domains/{domainId}/membership',[DomainMembershipController::class,'status'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::post('/domains/{domainId}/membership',[DomainMembershipController::class,'join'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::delete('/domains/{domainId}/membership',[DomainMembershipController::class,'leave'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::get('/domains/{domainId}/members',[DomainMembershipController::class,'members'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::get('/domains/{domainId}/membership-requests',[DomainMembershipController::class,'requests'])->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::patch('/domains/{domainId}/membership-requests/{userId}/approve',[DomainMembershipController::class,'approve'])->whereNumber('userId')->where('domainId','(?:[0-9]+\.)*[0-9]+');
            Route::delete('/domains/{domainId}/members/{userId}',[DomainMembershipController::class,'remove'])->whereNumber('userId')->where('domainId','(?:[0-9]+\.)*[0-9]+');
        });
        Route::middleware(['scope:files.read'])->group(function (): void {
            Route::get('/files',[FileController::class,'index']);
            Route::get('/files/{id}',[FileController::class,'download'])->whereNumber('id');
        });
        Route::middleware(['scope:files.write'])->group(function (): void {
            Route::post('/files',[FileController::class,'store'])->middleware('api.file-uploads');
            Route::delete('/files/{id}',[FileController::class,'destroy'])->whereNumber('id');
        });
        Route::middleware(['scope:messages.read'])->group(function (): void {
            Route::get('/notifications',[NotificationController::class,'index']);
            Route::get('/notifications/unread-count',[NotificationController::class,'unreadCount']);
            Route::get('/messages',[MessageController::class,'index']);
            Route::get('/messages/{id}',[MessageController::class,'show'])->whereNumber('id');
        });
        Route::middleware(['scope:messages.write'])->group(function (): void {
            Route::post('/messages',[MessageController::class,'store'])->middleware('throttle:30,1');
            Route::delete('/messages/{id}',[MessageController::class,'destroy'])->whereNumber('id');
            Route::patch('/messages/{id}/read',[MessageController::class,'markRead'])->whereNumber('id');
            Route::patch('/notifications/{id}/read',[NotificationController::class,'markRead'])->whereNumber('id');
        });
        Route::middleware(['scope:bookings.read'])->group(function (): void {
            Route::get('/bookings',[BookingController::class,'index']);
            Route::get('/bookings/{booking}/download',[BookingController::class,'download'])->whereNumber('booking');
        });
        Route::middleware(['scope:bookings.write'])->group(function (): void {
            Route::post('/posts/{post}/bookings',[BookingController::class,'store'])->whereNumber('post')->middleware('throttle:30,1');
            Route::post('/bookings/{booking}/upload',[BookingController::class,'upload'])->whereNumber('booking')->middleware('throttle:30,1');
            Route::patch('/bookings/{booking}/cancel',[BookingController::class,'cancel'])->whereNumber('booking')->middleware('throttle:30,1');
            Route::patch('/bookings/{booking}/reject',[BookingController::class,'reject'])->whereNumber('booking')->middleware('throttle:30,1');
        });
        Route::middleware(['scope:users.read'])->group(function (): void {
            Route::get('/users',[UserController::class,'index']);
            Route::get('/users/{id}',[UserController::class,'show'])->whereNumber('id');
        });
        Route::middleware(['scope:users.write'])->group(function (): void {
            Route::post('/users',[UserController::class,'store']);
            Route::match(['put','patch'],'/users/{id}',[UserController::class,'update'])->whereNumber('id');
            Route::delete('/users/{id}',[UserController::class,'destroy'])->whereNumber('id');
        });
    });
    Route::middleware([EnsureDemoTasksTable::class,ApiTokenMiddleware::class,'scope:demo.tasks.write'])->group(function (): void {
        Route::post('/demo/tasks',[DemoTaskController::class,'store']);
        Route::put('/demo/tasks/{id}',[DemoTaskController::class,'update'])->whereNumber('id');
        Route::patch('/demo/tasks/{id}',[DemoTaskController::class,'update'])->whereNumber('id');
        Route::delete('/demo/tasks/{id}',[DemoTaskController::class,'destroy'])->whereNumber('id');
    });
});
