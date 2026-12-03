<?php

namespace App\Modules\Identity\Domain\Services;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Exceptions\CannotAssignSuperAdminRoleException;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Exceptions\LastSuperAdminException;
use Spatie\Permission\Models\Role;

class SuperAdminGuard
{
    public function isSuperAdmin(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->relationLoaded('roles')) {
            return $user->roles->contains(
                static fn (Role $role): bool => $role->name === SystemRole::SUPER_ADMIN->value
            );
        }

        if (! $user->exists) {
            return false;
        }

        return $user->hasRole(SystemRole::SUPER_ADMIN->value, SystemPermission::GUARD);
    }

    /**
     * @param  list<int>  $roleIds
     *
     * @throws CannotAssignSuperAdminRoleException
     */
    public function assertCanAssignRoles(?User $actor, array $roleIds): void
    {
        if ($actor === null || $roleIds === [] || $this->isSuperAdmin($actor)) {
            return;
        }

        $superAdminRoleId = $this->superAdminRoleId();

        if ($superAdminRoleId !== null && in_array($superAdminRoleId, array_map('intval', $roleIds), true)) {
            throw new CannotAssignSuperAdminRoleException;
        }
    }

    /**
     * @throws CannotModifySuperAdminException
     */
    public function assertCanModifyUser(?User $actor, User $target): void
    {
        if ($actor === null || $this->isSuperAdmin($actor)) {
            return;
        }

        if ($this->isSuperAdmin($target)) {
            throw new CannotModifySuperAdminException;
        }
    }

    /**
     * @param  list<int>|null  $nextRoleIds
     * @param  list<int>  $excludedUserIds
     *
     * @throws LastSuperAdminException
     */
    public function assertNotRemovingLastActiveSuperAdmin(
        User $target,
        ?array $nextRoleIds = null,
        bool $deactivating = false,
        array $excludedUserIds = [],
    ): void {
        if (! $target->is_active || ! $this->isSuperAdmin($target)) {
            return;
        }

        $superAdminRoleId = $this->superAdminRoleId();

        if ($superAdminRoleId === null) {
            return;
        }

        $isRemovingSuperAdminRole = $nextRoleIds !== null
            && ! in_array($superAdminRoleId, array_map('intval', $nextRoleIds), true);

        if (! $deactivating && ! $isRemovingSuperAdminRole) {
            return;
        }

        $excluded = array_values(array_unique(array_map('intval', [$target->id, ...$excludedUserIds])));

        $otherActiveSuperAdmins = User::query()
            ->where('is_active', true)
            ->whereNotIn('id', $excluded)
            ->whereHas('roles', static function ($query) use ($superAdminRoleId): void {
                $query->where('roles.id', $superAdminRoleId);
            })
            ->count();

        if ($otherActiveSuperAdmins === 0) {
            throw new LastSuperAdminException;
        }
    }

    public function superAdminRoleId(): ?int
    {
        $id = Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->where('name', SystemRole::SUPER_ADMIN->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
