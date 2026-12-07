<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Settings\Presentation\API\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function (): void {
    Route::get('settings', [SettingsController::class, 'show'])
        ->name('settings.show')
        ->middleware(['permission:'.SystemPermission::SETTINGS_VIEW->value, CacheResponse::for(lifetime: 300)]);

    Route::match(['put', 'patch'], 'settings', [SettingsController::class, 'update'])
        ->name('settings.update')
        ->middleware('permission:'.SystemPermission::SETTINGS_UPDATE->value);
});
