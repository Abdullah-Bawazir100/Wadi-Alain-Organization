<?php

use App\Modules\ActivityLogs\Presentation\API\Controllers\ActivityLogController;
use App\Modules\ActivityLogs\Presentation\API\Controllers\ActivityLogStatsController;
use App\Modules\ActivityLogs\Presentation\API\Controllers\WeeklyActivityLogStatsController;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function () {
    Route::get('activity-logs/stats/weekly', WeeklyActivityLogStatsController::class)
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW_STATS->value, CacheResponse::for(lifetime: 120)]);
    Route::get('activity-logs/stats', ActivityLogStatsController::class)
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW_STATS->value, CacheResponse::for(lifetime: 120)]);
    Route::get('activity-logs/weeks/{week}', [ActivityLogController::class, 'byWeek'])
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW->value, CacheResponse::for(lifetime: 120)]);
    Route::get('activity-logs/subject/{module}/{subjectId}', [ActivityLogController::class, 'forSubject'])
        ->whereNumber('subjectId')
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW->value, CacheResponse::for(lifetime: 30)]);
    Route::get('activity-logs', [ActivityLogController::class, 'index'])
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW->value, CacheResponse::for(lifetime: 30)]);
    Route::get('activity-logs/{activityLog}', [ActivityLogController::class, 'show'])
        ->whereNumber('activityLog')
        ->middleware(['permission:'.SystemPermission::ACTIVITY_LOGS_VIEW->value, CacheResponse::for(lifetime: 600)]);
});
