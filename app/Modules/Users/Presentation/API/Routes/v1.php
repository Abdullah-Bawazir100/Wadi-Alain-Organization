<?php

use App\Modules\Users\Presentation\API\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'password.changed'])->group(function () {
    Route::get('users', [UserController::class, 'index'])
        ->middleware(CacheResponse::for(lifetime: 120));
    Route::post('users', [UserController::class, 'store']);
});
