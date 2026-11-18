<?php

use App\Modules\Departments\Presentation\API\Controllers\DepartmentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


// Department Routes
Route::apiResource('/departments' , DepartmentController::class);
