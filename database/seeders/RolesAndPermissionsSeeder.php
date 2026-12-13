<?php

namespace Database\Seeders;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = SystemPermission::GUARD;

        foreach (SystemPermission::cases() as $permissionCase) {
            Permission::query()->updateOrCreate(
                [
                    'name' => $permissionCase->value,
                    'guard_name' => $guard,
                ],
                [
                    'group' => $permissionCase->group(),
                    'label' => $permissionCase->label(),
                ]
            );
        }

        // Remove obsolete shared_links permissions superseded by separated cases
        Permission::query()
            ->where('guard_name', $guard)
            ->where('group', 'shared_links')
            ->whereNotIn('name', SystemPermission::values())
            ->delete();

        $superAdminRole = Role::query()->updateOrCreate(
            [
                'name' => SystemRole::SUPER_ADMIN->value,
                'guard_name' => $guard,
            ],
            [
                'label' => SystemRole::SUPER_ADMIN->label(),
                'description' => SystemRole::SUPER_ADMIN->description(),
                'is_system' => true,
                'is_template' => true,
            ]
        );

        $superAdminRole->syncPermissions(SystemPermission::values());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
