<?php

use App\Modules\Auth\Presentation\API\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:30,1');
Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-otp');
Route::post('auth/forgot-password/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:auth-otp');
Route::post('auth/forgot-password/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth-otp');

Route::post('auth/change-password', [AuthController::class, 'changePassword'])->middleware(['auth:sanctum', 'user.active', 'throttle:auth-password']);
Route::post('auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('auth/me', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'user.active', 'password.changed']);
Route::match(['put', 'patch'], 'auth/me', [AuthController::class, 'updateProfile'])
    ->middleware(['auth:sanctum', 'user.active', 'password.changed', 'throttle:uploads']);
Route::match(['put', 'patch'], 'auth/me/password', [AuthController::class, 'updatePassword'])
    ->middleware(['auth:sanctum', 'user.active', 'password.updatable', 'throttle:auth-password']);
