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
     * Blocks access to the system when a non-super-admin user belongs to one or more
     * departments and has NO active department where their membership is also active.
     *
     * @throws DepartmentDeactivatedException
     */
    public function assertHasActiveDepartmentAccess(?User $user): void
    {
        if ($user === null || ! $user->exists || $this->superAdminGuard->isSuperAdmin($user)) {
            return;
        }

        $departments = $this->resolveUserDepartments($user);

        if ($departments->isEmpty()) {
            return;
        }

        $hasAnyActiveAccess = $departments->contains(
            static fn (Department $department): bool => (bool) $department->is_active
                && (bool) ($department->pivot?->is_active ?? true)
        );

        if ($hasAnyActiveAccess) {
            return;
        }

        /** @var list<array{id: int, name: string}> $deactivatedDepartments */
        $deactivatedDepartments = $departments
            ->map(static fn (Department $department): array => [
                'id' => (int) $department->id,
                'name' => (string) $department->name,
            ])
            ->values()
            ->all();

        throw DepartmentDeactivatedException::allDepartmentsDeactivated($deactivatedDepartments);
    }

    public function hasActiveDepartmentAccess(?User $user): bool
    {
        try {
            $this->assertHasActiveDepartmentAccess($user);

            return true;
        } catch (DepartmentDeactivatedException) {
            return false;
        }
    }

    /**
     * Blocks a multi-department non-super-admin user from accessing a specific department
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
