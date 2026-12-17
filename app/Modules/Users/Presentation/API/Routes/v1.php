<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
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
    ->middleware('signed:relative,download')
    ->whereNumber(['user', 'attachment'])
    ->name('users.attachments.file');

Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function () {
    // Cached read endpoints (2 minutes) — permission middleware runs BEFORE cache
    Route::get('users/stats', UserStatsController::class)
        ->middleware(['permission:'.SystemPermission::USERS_VIEW_STATS->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/active', [UserController::class, 'active'])
        ->middleware(['permission:'.SystemPermission::USERS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/inactive', [UserController::class, 'inactive'])
        ->middleware(['permission:'.SystemPermission::USERS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/attachments', [UserAttachmentController::class, 'all'])
        ->middleware(['permission:'.SystemPermission::USER_ATTACHMENTS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users', [UserController::class, 'index'])
        ->middleware(['permission:'.SystemPermission::USERS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/{user}', [UserController::class, 'show'])
        ->whereNumber('user')
        ->middleware(['permission:'.SystemPermission::USERS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/{user}/attachments', [UserAttachmentController::class, 'index'])
        ->whereNumber('user')
        ->middleware(['permission:'.SystemPermission::USER_ATTACHMENTS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    Route::get('users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'show'])
        ->whereNumber(['user', 'attachment'])
        ->middleware(['permission:'.SystemPermission::USER_ATTACHMENTS_VIEW->value, CacheResponse::for(lifetime: 120)]);

    // Write endpoints (uncached — auto-invalidate cache via model events)
    Route::post('users', [UserController::class, 'store'])
        ->middleware(['permission:'.SystemPermission::USERS_CREATE->value, 'throttle:uploads']);

    Route::match(['put', 'patch'], 'users/{user}', [UserController::class, 'update'])
        ->whereNumber('user')
        ->middleware(['permission:'.SystemPermission::USERS_UPDATE->value, 'throttle:uploads']);

    Route::patch('users/{user}/activate', [UserController::class, 'activate'])
        ->whereNumber('user')
        ->middleware('permission:'.SystemPermission::USERS_ACTIVATE->value);

    Route::patch('users/{user}/deactivate', [UserController::class, 'destroy'])
        ->whereNumber('user')
        ->middleware('permission:'.SystemPermission::USERS_DEACTIVATE->value);

    Route::match(['patch', 'post'], 'users/department-status', [UserController::class, 'updateDepartmentStatus'])
        ->middleware('permission:'.SystemPermission::USERS_ACTIVATE->value.'|'.SystemPermission::USERS_DEACTIVATE->value);

    Route::post('users/{user}/attachments', [UserAttachmentController::class, 'store'])
        ->whereNumber('user')
        ->middleware(['permission:'.SystemPermission::USER_ATTACHMENTS_CREATE->value, 'throttle:uploads']);
    Route::match(['put', 'patch'], 'users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'update'])
        ->whereNumber(['user', 'attachment'])
        ->middleware(['permission:'.SystemPermission::USER_ATTACHMENTS_UPDATE->value, 'throttle:uploads']);
    Route::delete('users/{user}/attachments/{attachment}', [UserAttachmentController::class, 'destroy'])
        ->whereNumber(['user', 'attachment'])
        ->middleware('permission:'.SystemPermission::USER_ATTACHMENTS_DELETE->value);
});
