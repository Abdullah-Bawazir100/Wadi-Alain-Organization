<?php

use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentStatsController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentsWithUsersController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentUsersStatsController;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function () {
    // Cached read endpoints (5 minutes) — permission middleware runs BEFORE cache
    Route::get('departments/stats/users', DepartmentUsersStatsController::class)
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW_STATS->value, CacheResponse::for(lifetime: 300)]);
    Route::get('departments/stats', DepartmentStatsController::class)
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW_STATS->value, CacheResponse::for(lifetime: 300)]);
    Route::get('departments/with-users', DepartmentsWithUsersController::class)
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW->value, CacheResponse::for(lifetime: 300)]);
    Route::get('departments/inactive', [DepartmentController::class, 'inactive'])
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW->value, CacheResponse::for(lifetime: 300)]);
    Route::get('departments', [DepartmentController::class, 'index'])
        ->name('departments.index')
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW->value, CacheResponse::for(lifetime: 300)]);
    Route::get('departments/{department}', [DepartmentController::class, 'show'])
        ->whereNumber('department')
        ->name('departments.show')
        ->middleware(['permission:'.SystemPermission::DEPARTMENTS_VIEW->value, CacheResponse::for(lifetime: 300)]);

    // Write endpoints (uncached — auto-invalidate cache via model events)
    Route::post('departments', [DepartmentController::class, 'store'])
        ->name('departments.store')
        ->middleware('permission:'.SystemPermission::DEPARTMENTS_CREATE->value);

    Route::match(['put', 'patch'], 'departments/{department}', [DepartmentController::class, 'update'])
        ->whereNumber('department')
        ->name('departments.update')
        ->middleware('permission:'.SystemPermission::DEPARTMENTS_UPDATE->value);

    Route::patch('departments/{department}/activate', [DepartmentController::class, 'activate'])
        ->whereNumber('department')
        ->middleware('permission:'.SystemPermission::DEPARTMENTS_ACTIVATE->value);

    Route::patch('departments/{department}/deactivate', [DepartmentController::class, 'deactivate'])
        ->whereNumber('department')
        ->middleware('permission:'.SystemPermission::DEPARTMENTS_DEACTIVATE->value);
        
    Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])
        ->whereNumber('department')
        ->name('departments.destroy')
        ->middleware('permission:'.SystemPermission::DEPARTMENTS_DEACTIVATE->value);
});
