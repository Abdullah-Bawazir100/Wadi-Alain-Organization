<?php

use App\Modules\Home\Presentation\API\Controllers\HomeOverviewStatsController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::prefix('home')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed'])
    ->group(function (): void {
        Route::get('stats', HomeOverviewStatsController::class)
            ->name('home.stats')
            ->middleware(CacheResponse::for(lifetime: 120));
    });
