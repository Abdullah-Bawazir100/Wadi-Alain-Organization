<?php

namespace App\Modules\Identity\Domain\Services;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\PermissionEscalationException;
use Spatie\Permission\Models\Role;

class PermissionEscalationGuard
{
    public function __construct(
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * Ensure a non-super-admin actor only grants permissions they currently hold.
     *
     * @param  list<string>  $permissions
     *
     * @throws PermissionEscalationException
     */
    public function assertCanGrantPermissions(?User $actor, array $permissions): void
    {
        if ($actor === null || $permissions === [] || $this->superAdminGuard->isSuperAdmin($actor)) {
            return;
        }

        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();

        foreach ($permissions as $permission) {
            $normalized = trim($permission);

            if ($normalized === '*' || ! in_array($normalized, $actorPermissions, true)) {
                throw new PermissionEscalationException(
                    'لا يمكنك منح صلاحيات لا تمتلكها أو استخدام الرمز الشامل (*).'
                );
            }
        }
    }

    /**
     * Ensure a non-super-admin actor cannot modify/delete their own role
     * or a role holding permissions outside their own scope.
     *
     * @throws PermissionEscalationException
     */
    public function assertCanModifyRole(?User $actor, Role $role): void
    {
        if ($actor === null || $this->superAdminGuard->isSuperAdmin($actor)) {
            return;
        }

        $actorRoleIds = $actor->relationLoaded('roles')
            ? $actor->roles->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all()
            : $actor->roles()->pluck('roles.id')->map(static fn (mixed $id): int => (int) $id)->all();

        if (in_array((int) $role->id, $actorRoleIds, true)) {
            throw new PermissionEscalationException(
                'لا يمكنك تعديل أو حذف دور مرتبط بحسابك.'
            );
        }

        $rolePermissions = $role->relationLoaded('permissions')
            ? $role->permissions->pluck('name')->values()->all()
            : $role->permissions()->pluck('name')->values()->all();

        $this->assertCanGrantPermissions($actor, $rolePermissions);
    }
}
