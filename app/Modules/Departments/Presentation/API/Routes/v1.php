<?php

use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentStatsController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentsWithUsersController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentUsersStatsController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'password.changed'])->group(function () {
    // Cached read endpoints (5 minutes)
    Route::middleware(CacheResponse::for(lifetime: 300))->group(function () {
        Route::get('departments/stats/users', DepartmentUsersStatsController::class);
        Route::get('departments/stats', DepartmentStatsController::class);
        Route::get('departments/with-users', DepartmentsWithUsersController::class);
        Route::get('departments/inactive', [DepartmentController::class, 'inactive']);
        Route::apiResource('departments', DepartmentController::class)
            ->only(['index', 'show'])
            ->whereNumber('department');
    });

    // Write endpoints (uncached — auto-invalidate cache via model events)
    Route::patch('departments/{department}/deactivate', [DepartmentController::class, 'deactivate'])->whereNumber('department');
    Route::patch('departments/{department}/activate', [DepartmentController::class, 'activate'])->whereNumber('department');
    Route::apiResource('departments', DepartmentController::class)
        ->only(['store', 'update', 'destroy'])
        ->whereNumber('department');
});
