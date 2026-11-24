<?php

use App\Modules\Users\Presentation\API\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'password.changed'])->group(function () {
    // Cached read endpoints (2 minutes)
    Route::middleware(CacheResponse::for(lifetime: 120))->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user');
    });

    // Write endpoints (uncached — auto-invalidate cache via model events)
    Route::post('users', [UserController::class, 'store']);
    Route::patch('users/{user}/activate', [UserController::class, 'activate'])->whereNumber('user');
    Route::patch('users/{user}/deactivate', [UserController::class, 'destroy'])->whereNumber('user');
});
