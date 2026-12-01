<?php

use App\Modules\Users\Presentation\API\Controllers\UserAttachmentController;
use App\Modules\Users\Presentation\API\Controllers\UserController;
use App\Modules\Users\Presentation\API\Controllers\UserStatsController;
use App\Modules\Users\Presentation\API\Middleware\AuthorizeUserImageAccess;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

// Signed or Bearer-authenticated user image endpoint
Route::get('users/{user}/image', [UserController::class, 'image'])
    ->middleware(AuthorizeUserImageAccess::class)
    ->whereNumber('user')
    ->name('users.image');

Route::get('users/{user}/attachments/{attachment}/file', [UserAttachmentController::class, 'file'])
    ->middleware('signed:download')
    ->whereNumber(['user', 'attachment'])
    ->name('users.attachments.file');

Route::middleware(['auth:sanctum', 'password.changed'])->group(function () {
    // Cached read endpoints (2 minutes)
    Route::middleware(CacheResponse::for(lifetime: 120))->group(function () {
        Route::get('users/stats', UserStatsController::class);
        Route::get('users/active', [UserController::class, 'active']);
        Route::get('users/inactive', [UserController::class, 'inactive']);
        Route::get('users/attachments', [UserAttachmentController::class, 'all']);
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user');
        Route::get('users/{user}/attachments', [UserAttachmentController::class, 'index'])->whereNumber('user');
        Route::get('users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'show'])->whereNumber(['user', 'attachment']);
    });

    // Write endpoints (uncached — auto-invalidate cache via model events)
    Route::post('users', [UserController::class, 'store']);
    Route::match(['put', 'patch'], 'users/{user}', [UserController::class, 'update'])->whereNumber('user');
    Route::patch('users/{user}/activate', [UserController::class, 'activate'])->whereNumber('user');
    Route::patch('users/{user}/deactivate', [UserController::class, 'destroy'])->whereNumber('user');

    Route::post('users/{user}/attachments', [UserAttachmentController::class, 'store'])->whereNumber('user');
    Route::match(['put', 'patch'], 'users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'update'])
        ->whereNumber(['user', 'attachment']);
    Route::delete('users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'destroy'])
        ->whereNumber(['user', 'attachment']);
});
