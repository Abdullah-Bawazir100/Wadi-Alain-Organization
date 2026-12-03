<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Presentation\API\Controllers\PermissionController;
use App\Modules\Identity\Presentation\API\Controllers\RoleController;
use App\Modules\Identity\Presentation\API\Controllers\RoleStatsController;
use App\Modules\Identity\Presentation\API\Controllers\UserRoleController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::middleware(['auth:sanctum', 'user.active', 'password.changed'])->group(function () {
    // System permissions (read-only, seeded via RolesAndPermissionsSeeder)
    Route::get('permissions', PermissionController::class)
        ->middleware(['permission:'.SystemPermission::ROLES_VIEW->value, CacheResponse::for(lifetime: 300)]);

    // Roles management (CRUD & stats)
    Route::get('roles/stats', RoleStatsController::class)
        ->middleware(['permission:'.SystemPermission::ROLES_VIEW->value, CacheResponse::for(lifetime: 300)]);

    Route::get('roles', [RoleController::class, 'index'])
        ->middleware(['permission:'.SystemPermission::ROLES_VIEW->value, CacheResponse::for(lifetime: 300)]);

    Route::get('roles/{role}', [RoleController::class, 'show'])
        ->whereNumber('role')
        ->middleware(['permission:'.SystemPermission::ROLES_VIEW->value, CacheResponse::for(lifetime: 300)]);

    Route::post('roles/create-template', [RoleController::class, 'store'])
        ->middleware('permission:'.SystemPermission::ROLES_CREATE->value);

    Route::match(['put', 'patch'], 'roles/{role}', [RoleController::class, 'update'])
        ->whereNumber('role')
        ->middleware('permission:'.SystemPermission::ROLES_UPDATE->value);

    Route::delete('roles/{role}', [RoleController::class, 'destroy'])
        ->whereNumber('role')
        ->middleware('permission:'.SystemPermission::ROLES_DELETE->value);

    // Assign / sync roles & custom permissions for users
    Route::post('roles/assign-template', [UserRoleController::class, 'assignTemplate'])
        ->middleware('permission:'.SystemPermission::USERS_ASSIGN_ROLES->value);

    Route::post('roles/assign-custom', [UserRoleController::class, 'assignCustom'])
        ->middleware('permission:'.SystemPermission::USERS_ASSIGN_ROLES->value);

    Route::put('users/{user}/roles', [UserRoleController::class, 'update'])
        ->whereNumber('user')
        ->middleware('permission:'.SystemPermission::USERS_ASSIGN_ROLES->value);
});
