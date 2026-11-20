<?php

use App\Modules\ActivityLogs\Presentation\API\Controllers\ActivityLogController;
use App\Modules\ActivityLogs\Presentation\API\Controllers\ActivityLogStatsController;
use App\Modules\ActivityLogs\Presentation\API\Controllers\WeeklyActivityLogStatsController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentStatsController;
use Illuminate\Support\Facades\Route;

// Departments
Route::get('departments/stats', DepartmentStatsController::class);
Route::get('departments/inactive', [DepartmentController::class, 'inactive']);
Route::patch('departments/{department}/deactivate', [DepartmentController::class, 'deactivate'])->whereNumber('department');
Route::patch('departments/{department}/activate', [DepartmentController::class, 'activate'])->whereNumber('department');
Route::apiResource('departments', DepartmentController::class)->whereNumber('department');

// Activity Logs
Route::get('activity-logs/stats/weekly', WeeklyActivityLogStatsController::class);
Route::get('activity-logs/stats', ActivityLogStatsController::class);
Route::get('activity-logs/weeks/{week}', [ActivityLogController::class, 'byWeek']);
Route::get('activity-logs/subject/{module}/{subjectId}', [ActivityLogController::class, 'forSubject'])->whereNumber('subjectId');
Route::get('activity-logs', [ActivityLogController::class, 'index']);
Route::get('activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->whereNumber('activityLog');
