<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;

Route::prefix('departments')->group(function () {
    Route::apiResource('/' , DepartmentController::class);
});
