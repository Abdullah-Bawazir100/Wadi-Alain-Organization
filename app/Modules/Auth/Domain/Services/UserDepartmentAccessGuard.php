<?php

namespace App\Modules\Auth\Domain\Services;

use App\Models\Department;
use App\Models\User;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use Illuminate\Support\Collection;

class UserDepartmentAccessGuard
{
    public function __construct(
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * System-wide entry is controlled solely by `users.is_active`.
     * Users whose department (or membership in `departments_users`) is deactivated
     * are still permitted to log in and use non-department / general resources.
     */
    public function assertHasActiveDepartmentAccess(?User $user): void
    {
        // Intentionally left permissive: department deactivation only restricts
        // department-scoped resources (e.g. department endpoints & department archive folders),
        // never blocking login when the user account itself is active (`users.is_active = true`).
    }

    public function hasActiveDepartmentAccess(?User $user): bool
    {
        return $user !== null && $user->exists && (bool) $user->is_active;
    }

    /**
     * Blocks a non-super-admin user from accessing a specific department
     * in which they belong while that department (or their membership in it) is deactivated.
     *
     * @throws DepartmentDeactivatedException
     */
    public function assertCanAccessDepartment(?User $user, int $departmentId): void
    {
        if ($user === null || ! $user->exists || $this->superAdminGuard->isSuperAdmin($user)) {
            return;
        }

        $departments = $this->resolveUserDepartments($user);

        /** @var Department|null $matched */
        $matched = $departments->first(
            static fn (Department $department): bool => (int) $department->id === $departmentId
        );

        if ($matched === null) {
            return;
        }

        $isDepartmentActive = (bool) $matched->is_active;
        $isActiveInDepartment = (bool) ($matched->pivot?->is_active ?? true);

        if (! $isDepartmentActive || ! $isActiveInDepartment) {
            throw DepartmentDeactivatedException::forDepartment(
                departmentId: (int) $matched->id,
                departmentName: (string) $matched->name,
            );
        }
    }

    /**
     * @return Collection<int, Department>
     */
    private function resolveUserDepartments(User $user): Collection
    {
        if ($user->relationLoaded('departments')) {
            return $user->departments;
        }

        return $user->departments()->get();
    }
}
