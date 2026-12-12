<?php
declare(strict_types=1);

use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\DomainController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\ApiTokenMiddleware;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Versioned REST API
|--------------------------------------------------------------------------
| Laravel's api: route registration already adds the /api prefix.
| Keep this file's prefix at /v1 so public URLs are /api/v1/...
*/
Route::prefix('v1')->group(function (): void {
    // Public read endpoints.
    Route::get('/posts', [PostController::class, 'index']);
    Route::get('/posts/{id}', [PostController::class, 'show'])->whereNumber('id');
    Route::get('/comments', [CommentController::class, 'index']);
    Route::get('/comments/{id}', [CommentController::class, 'show'])->whereNumber('id');
    Route::get('/domains', [DomainController::class, 'index']);
    Route::get('/domains/{id}', [DomainController::class, 'show']);

    // Public authentication endpoints.
    Route::post('/auth/register', [UserController::class, 'register']);
    Route::post('/auth/login', [UserController::class, 'login']);

    // All writes and private user endpoints require a bearer token.
    Route::middleware([ApiTokenMiddleware::class])->group(function (): void {
        Route::get('/auth/me', [UserController::class, 'me']);
        Route::post('/auth/logout', [UserController::class, 'logout']);

        Route::apiResource('posts', PostController::class)->except(['index', 'show']);
        Route::apiResource('comments', CommentController::class)->except(['index', 'show']);

        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{id}', [UserController::class, 'show'])->whereNumber('id');
        Route::post('/users', [UserController::class, 'store']);
        Route::match(['put', 'patch'], '/users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');

        Route::post('/domains', [DomainController::class, 'store']);
        Route::match(['put', 'patch'], '/domains/{id}', [DomainController::class, 'update']);
        Route::delete('/domains/{id}', [DomainController::class, 'destroy']);
    });

    foreach (glob(base_path('plugins/*/routes/api.php')) ?: [] as $file) {
        require $file;
    }
});
