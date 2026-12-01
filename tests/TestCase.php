<?php

namespace Tests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsSuperAdmin(?User $user = null): User
    {
        if (! Role::query()->where('name', SystemRole::SUPER_ADMIN->value)->where('guard_name', SystemPermission::GUARD)->exists()) {
            $this->seed(RolesAndPermissionsSeeder::class);
        }

        $user ??= User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );

        if (! $user->hasRole(SystemRole::SUPER_ADMIN->value)) {
            $user->assignRole(SystemRole::SUPER_ADMIN->value);
        }

        Sanctum::actingAs($user, ['*']);

        return $user;
    }
}
