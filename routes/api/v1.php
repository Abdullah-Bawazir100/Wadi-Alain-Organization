<?php

use App\Http\Controllers\Api\V1\S3TestController;
use Illuminate\Support\Facades\Route;

require app_path('Modules/Auth/Presentation/API/Routes/v1.php');
require app_path('Modules/Identity/Presentation/API/Routes/v1.php');
require app_path('Modules/Departments/Presentation/API/Routes/v1.php');
require app_path('Modules/Users/Presentation/API/Routes/v1.php');
require app_path('Modules/ActivityLogs/Presentation/API/Routes/v1.php');
require app_path('Modules/Settings/Presentation/API/Routes/v1.php');

// Experimental AWS S3 test endpoints (authenticated users)
Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function (): void {
    Route::post('s3-test/upload', [S3TestController::class, 'upload'])->middleware('throttle:uploads');
    Route::get('s3-test/files', [S3TestController::class, 'index']);
});
