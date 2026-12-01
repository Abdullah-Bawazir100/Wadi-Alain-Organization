<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        if (! Role::query()->where('name', SystemRole::SUPER_ADMIN->value)->where('guard_name', SystemPermission::GUARD)->exists()) {
            $this->call(RolesAndPermissionsSeeder::class);
        }

        $admin = User::query()->firstOrCreate(
            ['user_name' => 'admin'],
            [
                'name' => 'مدير النظام',
                'phone' => '770000000',
                'email' => 'admin@wadialain.org',
                'password' => 'Admin@12345',
                'is_active' => true,
                'must_change_password' => false,
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole(SystemRole::SUPER_ADMIN->value)) {
            $admin->assignRole(SystemRole::SUPER_ADMIN->value);
        }
    }
}
