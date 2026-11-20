<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;
use App\Modules\Departments\Presentation\API\Controllers\DepartmentInvokeController;

Route::apiResource('departments' , DepartmentController::class);
Route::get('deactivate-departments' , [DepartmentInvokeController::class , 'index']);
Route::get('count-departments' , [DepartmentInvokeController::class , 'countDepartments']);
